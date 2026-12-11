<?php
namespace Astound\Affirm\Model\Express\PDP;

use Astound\Affirm\Api\ExpressProductCheckoutInterface;
use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Model\Config;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Model\Quote\Item\CartItemOptionsProcessor;
use Magento\Quote\Model\QuoteFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Express Checkout from the product page. The product goes in a quote of its own that is never put in the shopper's
 * session, so the shopper's cart is left alone and only this product is bought. Affirm's callbacks find the quote by
 * its reserved order id, and the confirmation URL carries its signed id (see ProductQuoteSigner).
 */
class ProductDetailPageCheckoutManager implements ExpressProductCheckoutInterface
{
    /** @var Config */
    private $config;

    /** @var ProductRepositoryInterface */
    private $productRepository;

    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var QuoteFactory */
    private $quoteFactory;

    /** @var CartRepositoryInterface */
    private $cartRepository;

    /** @var AffirmCheckoutManager */
    private $checkoutManager;

    /** @var ProductSupport */
    private $productSupport;

    /** @var ProductQuoteSigner */
    private $signer;

    /** @var CustomerSession */
    private $customerSession;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var CartItemOptionsProcessor */
    private $cartItemOptionsProcessor;

    /**
     * @param Config $config
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     * @param QuoteFactory $quoteFactory
     * @param CartRepositoryInterface $cartRepository
     * @param AffirmCheckoutManager $checkoutManager
     * @param ProductSupport $productSupport
     * @param ProductQuoteSigner $signer
     * @param CustomerSession $customerSession
     * @param UrlInterface $urlBuilder
     * @param CartItemOptionsProcessor $cartItemOptionsProcessor
     */
    public function __construct(
        Config $config,
        ProductRepositoryInterface $productRepository,
        StoreManagerInterface $storeManager,
        QuoteFactory $quoteFactory,
        CartRepositoryInterface $cartRepository,
        AffirmCheckoutManager $checkoutManager,
        ProductSupport $productSupport,
        ProductQuoteSigner $signer,
        CustomerSession $customerSession,
        UrlInterface $urlBuilder,
        CartItemOptionsProcessor $cartItemOptionsProcessor
    ) {
        $this->config = $config;
        $this->productRepository = $productRepository;
        $this->storeManager = $storeManager;
        $this->quoteFactory = $quoteFactory;
        $this->cartRepository = $cartRepository;
        $this->checkoutManager = $checkoutManager;
        $this->productSupport = $productSupport;
        $this->signer = $signer;
        $this->customerSession = $customerSession;
        $this->urlBuilder = $urlBuilder;
        $this->cartItemOptionsProcessor = $cartItemOptionsProcessor;
    }

    /**
     * @inheritdoc
     */
    public function initProductCheckout(CartItemInterface $cartItem)
    {
        if (!$this->config->isExpressCheckoutPdpActive()) {
            throw new LocalizedException(__('Affirm Express Checkout is not available.'));
        }
        $store = $this->storeManager->getStore();
        $product = $this->loadProduct($cartItem->getSku(), $store);
        $request = $this->buyRequest($product, $cartItem);

        $quote = $this->quoteFactory->create();
        $quote->setStoreId($store->getId());
        // Not assigned to the shopper: Magento would take a logged in customer's newest active quote for their
        // cart. The group is the shopper's, so prices are the ones the page showed. Confirmation assigns the
        // customer when their session is there.
        $quote->setData('customer_group_id', (int)$this->customerSession->getCustomerGroupId());
        $quote->setData('customer_is_guest', 1);
        $quote->setData('is_active', 1);
        // Totals are collected per address, so a quote with none has a subtotal of 0 (the cart's quote has them
        // from earlier steps); this one is built from nothing
        $quote->getBillingAddress();
        $quote->getShippingAddress();

        $item = $quote->addProduct($product, $request);
        if (is_string($item)) {
            // Out of stock, quantity limits and options that are required but missing come back as text
            throw new LocalizedException(__($item));
        }
        $quote->collectTotals();
        $this->cartRepository->save($quote);

        $checkout = json_decode($this->checkoutManager->initCheckoutForQuote($quote, true), true);
        if (empty($checkout['express_checkout'])) {
            throw new LocalizedException(__('Affirm Express Checkout is not available.'));
        }
        $quoteId = (int)$quote->getId();
        $checkout['merchant_urls'] = [
            'user_confirmation_url' => $this->urlBuilder->getUrl('affirm/payment/confirm', [
                '_secure' => true,
                '_query' => [
                    'express_quote_id' => $quoteId,
                    'express_quote_sig' => $this->signer->sign($quoteId)
                ]
            ]),
            // Back to the product, not to the checkout
            'user_cancel_url' => $product->getProductUrl()
        ];

        return json_encode($checkout);
    }

    /**
     * @param string|null $sku
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @return \Magento\Catalog\Model\Product
     * @throws LocalizedException
     */
    private function loadProduct($sku, $store)
    {
        try {
            $product = $this->productRepository->get((string)$sku, false, $store->getId());
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('This product is not available.'));
        }
        $inWebsite = in_array((int)$store->getWebsiteId(), array_map('intval', (array)$product->getWebsiteIds()), true);
        if (!$inWebsite || !$this->productSupport->isSupported($product)) {
            throw new LocalizedException(__('This product cannot be bought with Affirm Express Checkout.'));
        }
        return $product;
    }

    /**
     * The quantity and options of the item in the shape Quote::addProduct() takes, converted the way the cart API
     * does it (CartItemPersister): configurable_item_options to super_attribute, bundle_options to bundle_option and
     * bundle_option_qty, custom_options to options.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param CartItemInterface $cartItem
     * @return DataObject
     * @throws LocalizedException
     */
    private function buyRequest($product, CartItemInterface $cartItem)
    {
        $qty = $cartItem->getQty();
        if (!is_numeric($qty) || $qty <= 0) {
            throw new LocalizedException(__('Please enter a valid quantity.'));
        }
        $request = $this->cartItemOptionsProcessor->getBuyRequest($product->getTypeId(), $cartItem);

        // A product without options comes back as the quantity alone
        return $request instanceof DataObject ? $request : new DataObject(['qty' => (float)$qty]);
    }
}

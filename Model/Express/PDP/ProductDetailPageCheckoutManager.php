<?php
namespace Astound\Affirm\Model\Express\PDP;

use Astound\Affirm\Api\ExpressProductCheckoutInterface;
use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Model\Config;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Api\GuestCartManagementInterface;
use Magento\Quote\Api\GuestCartRepositoryInterface;
use Magento\Quote\Model\Quote\Item\CartItemOptionsProcessor;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Express Checkout from the product page. The product goes in a quote of its own that is never put in the shopper's
 * session, so the shopper's cart is left alone and only this product is bought. Affirm's callbacks find the quote by
 * its reserved order id, and the confirmation URL carries its masked id (the id the guest cart API hands out), not
 * the internal one.
 */
class ProductDetailPageCheckoutManager implements ExpressProductCheckoutInterface
{
    /** @var Config */
    private $config;

    /** @var ProductRepositoryInterface */
    private $productRepository;

    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var GuestCartManagementInterface */
    private $guestCartManagement;

    /** @var GuestCartRepositoryInterface */
    private $guestCartRepository;

    /** @var CartRepositoryInterface */
    private $cartRepository;

    /** @var AffirmCheckoutManager */
    private $checkoutManager;

    /** @var ProductSupport */
    private $productSupport;

    /** @var CustomerSession */
    private $customerSession;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var CartItemOptionsProcessor */
    private $cartItemOptionsProcessor;

    /** @var CookieManagerInterface */
    private $cookieManager;

    /** @var Request */
    private $request;

    /** @var AffirmLoggerInterface */
    private $logger;

    /**
     * @param Config $config
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     * @param GuestCartManagementInterface $guestCartManagement
     * @param GuestCartRepositoryInterface $guestCartRepository
     * @param CartRepositoryInterface $cartRepository
     * @param AffirmCheckoutManager $checkoutManager
     * @param ProductSupport $productSupport
     * @param CustomerSession $customerSession
     * @param UrlInterface $urlBuilder
     * @param CartItemOptionsProcessor $cartItemOptionsProcessor
     * @param CookieManagerInterface $cookieManager
     * @param Request $request
     * @param AffirmLoggerInterface $logger
     */
    public function __construct(
        Config $config,
        ProductRepositoryInterface $productRepository,
        StoreManagerInterface $storeManager,
        GuestCartManagementInterface $guestCartManagement,
        GuestCartRepositoryInterface $guestCartRepository,
        CartRepositoryInterface $cartRepository,
        AffirmCheckoutManager $checkoutManager,
        ProductSupport $productSupport,
        CustomerSession $customerSession,
        UrlInterface $urlBuilder,
        CartItemOptionsProcessor $cartItemOptionsProcessor,
        CookieManagerInterface $cookieManager,
        Request $request,
        AffirmLoggerInterface $logger
    ) {
        $this->config = $config;
        $this->productRepository = $productRepository;
        $this->storeManager = $storeManager;
        $this->guestCartManagement = $guestCartManagement;
        $this->guestCartRepository = $guestCartRepository;
        $this->cartRepository = $cartRepository;
        $this->checkoutManager = $checkoutManager;
        $this->productSupport = $productSupport;
        $this->customerSession = $customerSession;
        $this->urlBuilder = $urlBuilder;
        $this->cartItemOptionsProcessor = $cartItemOptionsProcessor;
        $this->cookieManager = $cookieManager;
        $this->request = $request;
        $this->logger = $logger;
    }

    /**
     * @inheritdoc
     */
    public function initProductCheckout(CartItemInterface $cartItem)
    {
        if (!$this->config->isExpressCheckoutPdpActive()) {
            // Answered as a missing resource (404) rather than an error, as if the route were not there
            $this->logger->warning('Affirm express product checkout refused: the product page button is disabled');
            throw new NoSuchEntityException(__('Affirm Express Checkout is not available.'));
        }
        // A browser says which page it is calling from; one on another site is refused
        if (!$this->isSameOrigin()) {
            $this->logger->warning('Affirm express product checkout refused: the call comes from another site', [
                'origin' => (string)($this->request->getHeader('Origin') ?: $this->request->getHeader('Referer'))
            ]);
            throw new LocalizedException(__('Invalid request. Please refresh the page and try again.'));
        }
        // The route is anonymous and saves a quote, so it takes the form key of the page the shopper is on (sent as
        // the X-Form-Key header, which stays out of access logs and which another site cannot add to a form post
        // or send across origins without a preflight) and checks it against the form_key cookie of the same browser. Magento's
        // own validator compares with the session's key, which the cookie only reaches in a storefront request, not
        // in this API call, so a shopper on a cached page would be refused.
        if (!$this->isFormKeyValid()) {
            $this->logger->warning('Affirm express product checkout refused: missing or invalid form key', [
                'sku' => $cartItem->getSku()
            ]);
            throw new LocalizedException(__('Invalid form key. Please refresh the page and try again.'));
        }
        $store = $this->storeManager->getStore();
        $product = $this->loadProduct($cartItem->getSku(), $store);
        $request = $this->buyRequest($product, $cartItem);

        // The group and the store are part of it: a quote holds the prices of the group and store it was made for, so
        // one started as a guest, or in another store view, is not reused after logging in or switching
        $groupId = (int)$this->customerSession->getCustomerGroupId();
        $signature = md5(json_encode([(int)$product->getId(), $request->toArray(), $groupId, (int)$store->getId()]));
        $cachedQuote = $this->cachedQuote($signature);
        if ($cachedQuote) {
            $quote = $cachedQuote;
            $cartId = $this->customerSession->getAffirmExpressPdpQuote()['cart_id'];
        } else {
            // A guest cart of its own, never put in the shopper's session: Magento would take a logged in
            // customer's newest active quote for their cart. It comes with the store, both addresses (totals are
            // collected per address) and the guest flag; confirmation assigns the customer when their session is
            // there.
            $cartId = $this->guestCartManagement->createEmptyCart();
            $quote = $this->guestCartRepository->get($cartId);
            // The shopper's group, so prices are the ones the page showed
            $quote->setData('customer_group_id', $groupId);

            $item = $quote->addProduct($product, $request);
            if (is_string($item)) {
                // Out of stock, quantity limits and options that are required but missing come back as text
                $this->logger->warning('Affirm express product checkout: the product could not be added', [
                    'sku' => $cartItem->getSku(),
                    'reason' => $item
                ]);
                throw new LocalizedException(
                    __(
                        'The product %1 could not be added to the Affirm Express Checkout: %2',
                        $cartItem->getSku(),
                        $item
                    )
                );
            }
        }
        $quote->collectTotals();
        $this->cartRepository->save($quote);
        $this->customerSession->setAffirmExpressPdpQuote(['signature' => $signature, 'cart_id' => $cartId]);

        $checkout = json_decode($this->checkoutManager->initCheckoutForQuote($quote, true), true);
        if (empty($checkout['express_checkout'])) {
            $this->logger->error('Affirm express product checkout: the checkout came back without the express object', [
                'sku' => $cartItem->getSku(),
                'quote_id' => $quote->getId()
            ]);
            throw new LocalizedException(__('Affirm Express Checkout is not available.'));
        }
        $checkout['merchant_urls'] = [
            'user_confirmation_url' => $this->urlBuilder->getUrl('affirm/payment/confirm', [
                '_secure' => true,
                '_query' => ['express_cart_id' => $cartId]
            ]),
            // Back to the product, not to the checkout
            'user_cancel_url' => $product->getProductUrl()
        ];

        return json_encode($checkout);
    }

    /**
     * Whether the Origin header (the Referer when there is none) names this store's own host. Browsers always send
     * one of them with a POST and a page cannot change it, so this refuses a call made from another site. A script
     * can send any value, so it is no defence against one; and a call with neither header is let through, as some
     * privacy tools strip both.
     *
     * @return bool
     */
    private function isSameOrigin()
    {
        $source = $this->request->getHeader('Origin') ?: $this->request->getHeader('Referer');
        if (!is_string($source) || $source === '') {
            return true;
        }
        $host = parse_url($source, PHP_URL_HOST);
        if (!is_string($host)) {
            return false;
        }
        $allowed = [];
        foreach ([[], ['_secure' => true], ['_secure' => false]] as $params) {
            $allowedHost = parse_url((string)$this->urlBuilder->getBaseUrl($params), PHP_URL_HOST);
            if (is_string($allowedHost)) {
                $allowed[] = strtolower($allowedHost);
            }
        }

        return in_array(strtolower($host), $allowed, true);
    }

    /**
     * @return bool
     */
    private function isFormKeyValid()
    {
        $sent = $this->request->getHeader('X-Form-Key');
        $cookie = $this->cookieManager->getCookie('form_key');

        return is_string($sent) && $sent !== '' && is_string($cookie) && hash_equals($cookie, $sent);
    }

    /**
     * The quote this session started for the same product, quantity and options, if it can still be bought. Repeated
     * clicks and retries reuse it, so a session does not leave a quote behind on every call; one that is used,
     * expired or taken by a customer is left alone, and a different item gets a new quote.
     *
     * @param string $signature
     * @return \Magento\Quote\Model\Quote|null
     */
    private function cachedQuote($signature)
    {
        // The masked id of the quote this session started and a signature of the item it holds
        $saved = $this->customerSession->getAffirmExpressPdpQuote();
        if (!is_array($saved) || ($saved['signature'] ?? null) !== $signature || empty($saved['cart_id'])) {
            return null;
        }
        try {
            $quote = $this->guestCartRepository->get((string)$saved['cart_id']);
        } catch (NoSuchEntityException $e) {
            return null;
        }

        return $quote->getIsActive() && !$quote->getCustomerId() ? $quote : null;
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
            $this->logger->warning('Affirm express product checkout refused: unknown product', ['sku' => $sku]);
            throw new LocalizedException(__('This product is not available.'));
        }
        $inWebsite = in_array((int)$store->getWebsiteId(), array_map('intval', (array)$product->getWebsiteIds()), true);
        if (!$inWebsite || !$this->productSupport->isSupported($product)) {
            $this->logger->warning('Affirm express product checkout refused: the product cannot be bought with it', [
                'sku' => $sku,
                'type' => $product->getTypeId(),
                'in_website' => $inWebsite
            ]);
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
            $this->logger->warning('Affirm express product checkout refused: invalid quantity', [
                'sku' => $cartItem->getSku(),
                'qty' => $qty
            ]);
            throw new LocalizedException(__('Please enter a valid quantity.'));
        }
        $request = $this->cartItemOptionsProcessor->getBuyRequest($product->getTypeId(), $cartItem);

        // A product without options comes back as the quantity alone
        if (!$request instanceof DataObject) {
            $request = new DataObject();
        }

        // Whatever the processors put in, the quantity is the item's: addProduct() would buy 1 without it
        return $request->setQty((float)$qty);
    }
}

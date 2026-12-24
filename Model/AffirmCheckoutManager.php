<?php
/**
 * Astound
 * NOTICE OF LICENSE
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to codemaster@astoundcommerce.com so we can send you a copy immediately.
 *
 * @category  Affirm
 * @package   Astound_Affirm
 * @copyright Copyright (c) 2016 Astound, Inc. (http://www.astoundcommerce.com)
 * @license   http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Astound\Affirm\Model;

use Astound\Affirm\Api\AffirmCheckoutManagerInterface;
use Astound\Affirm\Gateway\Helper\Util;
use Astound\Affirm\Helper\FinancingProgram;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\ObjectManagerInterface;
use Astound\Affirm\Model\Config as Config;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Magento\Framework\Math\Random;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\UrlInterface;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Directory\Model\Region;

/**
 * Class AffirmCheckoutManager
 *
 * @package Astound\Affirm\Model
 */
class AffirmCheckoutManager implements AffirmCheckoutManagerInterface
{

    /**
     * Gift card id cart key
     *
     * @var string
     */
    const ID = 'i';

    /**
     * Gift card amount cart key
     *
     * @var string
     */
    const AMOUNT = 'a';

    /**
     * Injected checkout session
     *
     * @var Session
     */
    public $checkoutSession;

    /**
     * Injected model quote
     *
     * @var \Magento\Quote\Model\Quote
     */
    public $quote;

    /**
     * Injected repository
     *
     * @var \Magento\Quote\Api\CartRepositoryInterface
     */
    public $quoteRepository;

    /**
     * Object manager
     *
     * @var \Magento\Framework\ObjectManagerInterface
     */
    public $objectManager;

    /**
     * Product metadata
     *
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    public $productMetadata;

    /**
     * Module resource
     *
     * @var \Magento\Framework\Module\ResourceInterface
     */
    public $moduleResource;

    /**
     * Affirm financing program helper
     *
     * @var \Astound\Affirm\Helper\FinancingProgram
     */
    public $helper;

    /**
     * Affirm config model
     *
     * @var \Astound\Affirm\Model\Config
     */
    public $affirmConfig;

    /**
     * Affirm logging instance
     *
     * @var AffirmLoggerInterface
     */
    public $logger;

    /**
     * Affirm logging instance
     *
     * @var \Magento\Directory\Model\Region
     */
    public $region;

    /**
     * Catalog image helper, for the Express item images
     *
     * @var ImageHelper
     */
    private $imageHelper;

    /**
     * @var UrlInterface
     */
    private $urlBuilder;

    /**
     * @var ConfigProvider
     */
    private $configProvider;

    /**
     * Initialize affirm checkout
     *
     * @param Session                                    $checkoutSession
     * @param \Magento\Quote\Api\CartRepositoryInterface $quoteRepository
     * @param ProductMetadataInterface                   $productMetadata
     * @param \Magento\Framework\Module\ResourceInterface $moduleResource
     * @param ObjectManagerInterface                     $objectManager
     * @param FinancingProgram $helper
     * @param Config                                     $affirmConfig
     * @param AffirmLoggerInterface                                     $logger
     * @param Region                                     $region
     * @param ImageHelper                                $imageHelper
     * @param UrlInterface                               $urlBuilder
     * @param ConfigProvider                             $configProvider
     */
    public function __construct(
        Session $checkoutSession,
        \Magento\Quote\Api\CartRepositoryInterface $quoteRepository,
        ProductMetadataInterface $productMetadata,
        \Magento\Framework\Module\ResourceInterface $moduleResource,
        ObjectManagerInterface $objectManager,
        FinancingProgram $helper,
        Config $affirmConfig,
        AffirmLoggerInterface $logger,
        Region $region,
        ImageHelper $imageHelper,
        UrlInterface $urlBuilder,
        ConfigProvider $configProvider
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->quote = $this->checkoutSession->getQuote();
        $this->quoteRepository = $quoteRepository;
        $this->productMetadata = $productMetadata;
        $this->moduleResource = $moduleResource;
        $this->objectManager = $objectManager;
        $this->helper = $helper;
        $this->affirmConfig = $affirmConfig;
        $this->logger = $logger;
        $this->region = $region;
        $this->imageHelper = $imageHelper;
        $this->urlBuilder = $urlBuilder;
        $this->configProvider = $configProvider;
    }

    /**
     * Init checkout and get retrieve increment id
     * form affirm checkout
     *
     * @param bool $express True only when started from the Express Checkout button
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function initCheckout($express = false)
    {
        return $this->buildCheckout(express: $express, isShopperCart: true);
    }

    /**
     * Init checkout for a quote that is not the shopper's cart (the product page Express button buys from a quote
     * of its own). Not part of the web API interface, so a request cannot choose the quote.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param bool $express True only when started from the Express Checkout button
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function initCheckoutForQuote($quote, $express = true)
    {
        $this->quote = $quote;
        // The financing program is chosen from the quote's products, categories and total
        $this->helper->quote = $quote;

        return $this->buildCheckout(express: $express, isShopperCart: false);
    }

    /**
     * @param bool $express True only when started from the Express Checkout button
     * @param bool $isShopperCart False when the quote is not the one in the checkout session
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function buildCheckout($express, $isShopperCart)
    {
        // collection totals before submit
        $this->quote->collectTotals();
        $this->quote->reserveOrderId();
        $orderIncrementId = $this->quote->getReservedOrderId();
        $discountAmount = $this->quote->getBaseSubtotal() - $this->quote->getBaseSubtotalWithDiscount();
        $shippingAddress = $this->quote->getShippingAddress();

        $response = [];
        $random = new Random();
        $util = new Util($random);
        if ($discountAmount > 0.001) {
            $discountDescription = $shippingAddress->getDiscountDescription();
            $discountDescription = ($discountDescription) ? sprintf(__('Discount (%s)'), $discountDescription) :
                sprintf(__('Discount'));
            $response['discounts'][$discountDescription] = [
                'discount_amount' => $util->formatToCents($discountAmount),
                'discount_display_name' => $discountDescription
            ];
        }

        // Express: no billing address exists yet (Affirm collects it), so skip the country check.
        // A rejected country throws; the REST layer answers with an HTTP error and the checkout JS shows the message.
        if (!$express) {
            $country = $this
                ->quote
                ->getBillingAddress()
                ->getCountry();
            $result = $this->quote
                ->getPayment()
                ->getMethodInstance()
                ->canUseForCountry($country);
            if (!$result) {
                throw new \Magento\Framework\Exception\LocalizedException(
                    __('Your billing country isn\'t allowed by Affirm.')
                );
            }
        }
        if ($orderIncrementId) {
            $this->quoteRepository->save($this->quote);
            $response['order_increment_id'] = $orderIncrementId;
        }
        if ($this->productMetadata->getEdition() == 'Enterprise') {
            $giftWrapperItemsManager = $this->objectManager->create('Astound\Affirm\Api\GiftWrapManagerInterface');
            // The gift wrap manager reads the checkout session's cart, so it is skipped for any other quote
            $wrapped = $isShopperCart ? $giftWrapperItemsManager->getWrapItems() : null;
            if ($wrapped) {
                $response['wrapped_items'] = $wrapped;
            }
            $giftCards = $this->quote->getGiftCards();
            if ($giftCards) {
                $giftCards = json_decode($giftCards);
                foreach ($giftCards as $giftCard) {
                    $giftCardDiscountDescription = sprintf(__('Gift Card (%s)'), $giftCard[self::ID]);
                    $response['discounts'][$giftCardDiscountDescription] = [
                        'discount_amount' => $util->formatToCents($giftCard[self::AMOUNT]),
                        'discount_display_name' => $giftCardDiscountDescription
                    ];
                }
            }
        }


        $itemTypes = array();
        $items = $this->quote->getAllVisibleItems();
        foreach ($items as $item) {
            $itemTypes[] = $item->getProductType();
        }

        $response['product_types'] = array_unique($itemTypes);

        $productType = true;
        if (count($response['product_types'])  == 1 && ($response['product_types'][0] == 'downloadable' || $response['product_types'][0] == 'virtual'   )   ) {
            $productType = false;
        }

        $response['currency'] = $this->affirmConfig->getCurrency();


        $response['address'] = [
            'shipping' => $productType ? $this->getShippingAddress() :  $this->getBillingAddress(),
            'billing' => $this->getBillingAddress()
        ];

        $response['metadata'] = [
            'platform_type' => $this->productMetadata->getName() . ' 2',
            'platform_version' => $this->productMetadata->getVersion() . ' ' . $this->productMetadata->getEdition(),
            'platform_affirm' => $this->moduleResource->getDbVersion('Astound_Affirm'),
            'mode' => $this->affirmConfig->getCheckoutFlowType()
        ];
        $response = $this->applyExpressPayload(
            response: $response,
            express: $express,
            baseSubtotalWithDiscount: $this->quote->getBaseSubtotalWithDiscount(),
            util: $util
        );
        // The Express buttons' page config carries no confirm URL: their pages can be cached for every visitor, so
        // none may hold a visitor's signed quote. This response is built per shopper, on the click, and is never
        // cached, so the shopper's own confirm URL (signed for redirect flow) is added here. Only for the shopper's
        // cart: the product page purchase sets its own URLs.
        if ($isShopperCart && !empty($response['express_checkout'])) {
            $response['merchant_urls'] = [
                'user_confirmation_url' => $this->urlBuilder->getUrl(
                    'affirm/payment/confirm',
                    $this->configProvider->getConfirmUrlParams($this->quote)
                )
            ];
        }
        $financingProgramValue = $this->helper->getFinancingProgramValue();
        if ($financingProgramValue) {
            $response['financing_program'] = $financingProgramValue;
        }
        $log = [];
        $log['response'] = $response;
        $this->logger->debug('Astound\Affirm\Model\AffirmCheckoutManager::initCheckout', $log);
        return json_encode($response);
    }

    /**
     * Add the Express-only fields to the init payload. Only for the Express button with an active Express
     * config; the standard flow never depends on the config. Expects $response['metadata'] to be set.
     *
     * @param array $response
     * @param bool $express True only when started from the Express Checkout button
     * @param float $baseSubtotalWithDiscount Item cost after discounts, before tax and shipping
     * @param Util $util
     * @return array
     */
    protected function applyExpressPayload(array $response, $express, $baseSubtotalWithDiscount, Util $util)
    {
        if (!$express || !$this->affirmConfig->isExpressCheckoutActive()) {
            return $response;
        }
        $response['express_checkout'] = true;
        $response['metadata']['subtotal'] = $util->formatToCents($baseSubtotalWithDiscount);
        $response['items'] = $this->getExpressItems($util);
        return $response;
    }

    /**
     * The quote's visible items as Affirm's checkout items. Express starts from pages that only hold a cut-down
     * item list (the minicart shows the first few lines), so the full list comes from the quote.
     *
     * @param Util $util
     * @return array
     */
    private function getExpressItems(Util $util)
    {
        $items = [];
        foreach ($this->quote->getAllVisibleItems() as $item) {
            $product = $item->getProduct();
            $items[] = [
                'display_name' => $item->getName(),
                'sku' => $item->getSku(),
                'unit_price' => $util->formatToCents($item->getPrice()),
                'qty' => $item->getQty(),
                'item_image_url' => $this->imageHelper->init($product, 'mini_cart_product_thumbnail')->getUrl(),
                'item_url' => $product->getProductUrl()
            ];
        }
        return $items;
    }

    private function getShippingAddress(){
        $shippingAddress =  $this->quote->getShippingAddress();
        $shippingObject = array(
            'name' => array(
                'full_name' => $shippingAddress->getName(),
                'first' => $shippingAddress->getFirstname(),
                'last' => $shippingAddress->getLastname()
            ),
            'address'=>array(
                'line' => $shippingAddress->getStreet(),
                'city' => $shippingAddress->getCity(),
                'state' => $shippingAddress->getRegionCode() ? $shippingAddress->getRegionCode() : $this->getRegionCode($shippingAddress->getRegionId()),
                'postcode' =>$shippingAddress->getPostcode(),
                'country' =>$shippingAddress->getCountryId()
            )
        );
        return $shippingObject;
    }

    private function getBillingAddress(){
        $billingAddress =  $this->quote->getBillingAddress();
        $billingObject = array(
            'name' => array(
                'full_name' => $billingAddress->getName(),
                'first' => $billingAddress->getFirstname(),
                'last' => $billingAddress->getLastname()
            ),
            'address'=>array(
                'line' => $billingAddress->getStreet(),
                'city' => $billingAddress->getCity(),
                'state' => $billingAddress->getRegionCode() ? $billingAddress->getRegionCode() : $this->getRegionCode($billingAddress->getRegionId()),
                'postcode' =>$billingAddress->getPostcode(),
                'country' =>$billingAddress->getCountryId()
            )
        );

        return $billingObject;

    }

    private function getRegionCode( $regionID ){
        return $this->region->getCode();
    }
}

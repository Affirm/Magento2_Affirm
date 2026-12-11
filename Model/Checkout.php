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

use Magento\Quote\Api\CartManagementInterface;
use Magento\Checkout\Model\Session;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\ResourceModel\Report\Order;
use Magento\Customer\Api\Data\CustomerInterface as CustomerDataObject;
use Astound\Affirm\Model\Config as AffirmConfig;
use Magento\Quote\Model\QuoteManagement;
use Astound\Affirm\Model\Express\CheckoutReconciler;
use Astound\Affirm\Model\Ui\ConfigProvider;


/**
 * Class Checkout for Affirm
 * This class is a wrapper for the Affirm checkout process
 *
 * @package Astound\Affirm\Model
 */
class Checkout
{
    /**
     * Customer ID
     *
     * @var int
     */
    public $customerId;

    /**
     * Checkout session object
     *
     * @var \Magento\Checkout\Model\Session
     */
    public $checkoutSession;

    /**
     * Quote management object
     *
     * @var \Magento\Quote\Model\QuoteManagement
     */
    public $quoteManagement;

    /**
     * Current checkout quote
     *
     * @var \Magento\Quote\Model\Quote
     */
    public $quote;

    /**
     * Customer session object
     *
     * @var \Magento\Customer\Model\Session
     */
    public $customerSession;

    /**
     * Checkout helper data
     *
     * @var \Magento\Checkout\Helper\Data
     */
    public $checkoutData;

    /**
     * Magento order instance
     *
     * @var \Magento\Sales\Model\Order
     */
    public $order;

    /**
     * Order sender object
     *
     * @var \Magento\Sales\Model\Order\Email\Sender\OrderSender
     */
    public $orderSender;


    /**
     * Affirm payment config model
     *
     * @var \Astound\Affirm\Model\Config
     */
    public $config;

    /**
     * Express Checkout reconciler (applies Affirm's address and shipping choice to the quote)
     *
     * @var CheckoutReconciler
     */
    public $expressReconciler;

    /**
     * Init config object
     *
     * @param CartManagementInterface         $cartManagement
     * @param Session                         $checkoutSession
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Magento\Checkout\Helper\Data   $checkoutData
     * @param OrderSender                     $orderSender
     * @param Config                          $config
     * @param array                           $params
     */
    public function __construct(
        QuoteManagement $quoteManagement,
        Session $checkoutSession,
        \Magento\Customer\Model\Session $customerSession,
        \Magento\Checkout\Helper\Data $checkoutData,
        OrderSender $orderSender,
        AffirmConfig $config,
        CheckoutReconciler $expressReconciler,
        $params = array()
    ) {
        $this->expressReconciler = $expressReconciler;
        $this->checkoutSession = $checkoutSession;
        $this->quoteManagement = $quoteManagement;
        $this->quote = $this->checkoutSession->getQuote();
        $this->customerSession = $customerSession;
        $this->checkoutData = $checkoutData;
        $this->orderSender = $orderSender;
        $this->config = $config;
        if (isset($params['quote'])) {
            $this->quote = $params['quote'];
        }
        if (isset($params['config']) && $params['config'] instanceof AffirmConfig) {
            $this->config = $params['config'];
        }

        $this->customerSession = isset($params['session'])
        && $params['session'] instanceof \Magento\Customer\Model\Session ? $params['session'] : $customerSession;
    }

    /**
     * Place order based on prepared quote
     */
    public function place($token)
    {
        if (!$this->quote->getGrandTotal()) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __(
                    'Affirm can\'t process orders with a zero balance due. '
                    . 'To finish your purchase, please go through the standard checkout process.'
                )
            );
        }
        if (!$token) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __(
                    'Token is absent, some problem with response from Affirm happened.'
                )
            );
        }
        $this->initToken($token);
        if ($this->config->isExpressCheckoutEnabled()) {
            // Express: the shopper picked address and shipping inside Affirm, so rebuild the quote from
            // Affirm's checkout before totals are final. No-op for standard checkouts.
            $this->expressReconciler->reconcile(
                quote: $this->quote,
                token: $token,
                countryCode: $this->getCountryCodeByCurrency($this->quote->getQuoteCurrencyCode())[1]
            );
        }
        if ($this->getCheckoutMethod() == \Magento\Checkout\Model\Type\Onepage::METHOD_GUEST) {
            $this->prepareGuestQuote();
        }
        $this->quote->collectTotals();
        $this->ignoreAddressValidation();
        $this->order = $this->quoteManagement->submit($this->quote);

        switch ($this->order->getState()) {
            // even after placement paypal can disallow to authorize/capture, but will wait until bank transfers money
            case \Magento\Sales\Model\Order::STATE_PENDING_PAYMENT:
                // TODO
                break;
            // regular placement, when everything is ok
            case \Magento\Sales\Model\Order::STATE_PROCESSING:
            case \Magento\Sales\Model\Order::STATE_COMPLETE:
            case \Magento\Sales\Model\Order::STATE_PAYMENT_REVIEW:
                if (!$this->order->getEmailSent()) // Check if order confirmation has already been sent, prevent double email notification.
                    $this->orderSender->send(($this->order));
                $this->checkoutSession->start();
                break;
            default:
                break;
        }
    }

    /**
     * Place the order from the quote of a product page Express purchase instead of the session's cart. The quote
     * is not assigned to anyone, so a logged in shopper's order is theirs only when it is assigned here.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return $this
     */
    public function useExpressProductQuote($quote)
    {
        $this->quote = $quote;
        if ($this->getCustomerSession()->isLoggedIn()) {
            $quote->assignCustomer($this->getCustomerSession()->getCustomerDataObject());
            $quote->setCustomerIsGuest(false);
            $quote->setCheckoutMethod(\Magento\Checkout\Model\Type\Onepage::METHOD_CUSTOMER);
        }
        return $this;
    }

    /**
     * Retrieve customer session object
     *
     * @return \Magento\Customer\Model\Session
     */
    public function getCustomerSession()
    {
        return $this->customerSession;
    }

    /**
     * Get method checkout
     *
     * @return string
     */
    public function getCheckoutMethod()
    {
        if ($this->getCustomerSession()->isLoggedIn()) {
            return \Magento\Checkout\Model\Type\Onepage::METHOD_CUSTOMER;
        }
        if (!$this->quote->getCheckoutMethod()) {
            if ($this->checkoutData->isAllowedGuestCheckout($this->quote)) {
                $this->quote->setCheckoutMethod(\Magento\Checkout\Model\Type\Onepage::METHOD_GUEST);
            } else {
                $this->quote->setCheckoutMethod(\Magento\Checkout\Model\Type\Onepage::METHOD_REGISTER);
            }
        }
        return $this->quote->getCheckoutMethod();
    }

    /**
     * Prepare quote for guest checkout order submit
     *
     * @return $this
     */
    public function prepareGuestQuote()
    {
        $quote = $this->quote;
        $quote->setCustomerId(null)
            ->setCustomerEmail($quote->getBillingAddress()->getEmail())
            ->setCustomerIsGuest(true)
            ->setCustomerGroupId(\Magento\Customer\Model\Group::NOT_LOGGED_IN_ID);
        return $this;
    }

    /**
     * Make sure addresses will be saved without validation errors
     *
     * @return void
     */
    public function ignoreAddressValidation()
    {
        $this->quote->getBillingAddress()->setShouldIgnoreValidation(true);
        if (!$this->quote->getIsVirtual()) {
            $this->quote->getShippingAddress()->setShouldIgnoreValidation(true);
            if (!$this->config->getValue('requireBillingAddress')
                && !$this->quote->getBillingAddress()->getEmail()
            ) {
                $this->quote->getBillingAddress()->setSameAsBilling(1);
            }
        }
    }

    /**
     * Setter for customer
     *
     * @param CustomerDataObject $customerData
     * @return $this
     */
    public function setCustomerData(CustomerDataObject $customerData)
    {
        $this->quote->assignCustomer($customerData);
        $this->customerId = $customerData->getId();
        return $this;
    }

    /**
     * Retrieve order instance
     *
     * @return mixed
     */
    public function getOrder()
    {
        return $this->order;
    }

    /**
     * Init token
     * Save payment quote information to additional information
     *
     * @param string $token
     */
    public function initToken($token)
    {
        if ($token) {
            $payment = $this->quote->getPayment();
            // Express starts from the cart and skips the payment step. Magento can have saved another method on
            // the quote earlier (Check / Money Order after an attempt that failed), which would place an offline
            // order without Affirm's authorization. This runs only for Affirm's confirmation, so it is always Affirm.
            $payment->setMethod(ConfigProvider::CODE);
            $payment->setAdditionalInformation('checkout_token', $token);
            $quoteCurrencyCode = $payment->getQuote()->getCurrency()->getQuoteCurrencyCode();
            $countryCode = $this->getCountryCodeByCurrency($quoteCurrencyCode);
            $payment->setAdditionalInformation('country_code', $countryCode[1]);
            $payment->save();
        }
    }

    /**
     * Setter for customer with billing and shipping address changing ability
     *
     * @param CustomerDataObject $customerData
     * @param Address|null $billingAddress
     * @param Address|null $shippingAddress
     * @return $this
     */
    public function setCustomerWithAddressChange(
        CustomerDataObject $customerData,
        $billingAddress = null,
        $shippingAddress = null
    ) {
        $this->quote->assignCustomerWithAddressChange($customerData, $billingAddress, $shippingAddress);
        $this->customerId = $customerData->getId();
        return $this;
    }

    /**
     * Maps currency code to country code
     *
     * @param string $currencyCode
     * @return string
     */
    public function getCountryCodeByCurrency($currencyCode)
    {
        $currency_map = array(
            "USD" => ['US','USA'],
            "CAD" => ['CA','CAN']
        );
        return $currency_map[$currencyCode];
    }
}

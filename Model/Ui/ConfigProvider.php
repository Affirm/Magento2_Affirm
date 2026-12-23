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

namespace Astound\Affirm\Model\Ui;

use Magento\Framework\UrlInterface;
use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Payment\Gateway\ConfigInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ProductMetadataInterface;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Model\CheckoutFlowType;
use Astound\Affirm\Model\Config as ConfigAffirm;
use Astound\Affirm\Model\Payment\ConfirmUrlSignature;

/**
 * Class ConfigProvider
 * Config provider for the payment method
 *
 * @package Astound\Affirm\Model\Ui
 */
class ConfigProvider implements ConfigProviderInterface
{
    /**#@+
     * Define constants
     */
    const CODE = 'affirm_gateway';
    const SUCCESS = 0;
    const FRAUD = 1;
    /**#@-*/

    /**
     * Affirm config model
     *
     * @var \Astound\Affirm\Model\Config
     */
    public $affirmConfig;

    /**
     * Injected config object
     *
     * @var \Magento\Payment\Gateway\ConfigInterface
     */
    public $config;

    /**
     * Injected url builder
     *
     * @var \Magento\Framework\UrlInterface
     */
    public $urlBuilder;

    /**
     * Product metadata object
     *
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    public $productMetadata;

    /**
     * Checkout session
     *
     * @var \Magento\Checkout\Model\Session
     */
    public $checkoutSession;

    /**
     * @var AffirmLoggerInterface
     */
    private $logger;

    /**
     * @var ConfirmUrlSignature
     */
    private $confirmUrlSignature;

    /**
     * Inject all needed object for getting data from config
     *
     * @param ConfigInterface          $config
     * @param UrlInterface             $urlInterface
     * @param CheckoutSession          $checkoutSession
     * @param ProductMetadataInterface $productMetadata
     * @param ConfigAffirm             $configAffirm
     * @param Logger                   $logger
     * @param ConfirmUrlSignature       $confirmUrlSignature
     */
    public function __construct(
        ConfigInterface $config,
        UrlInterface $urlInterface,
        CheckoutSession $checkoutSession,
        ProductMetadataInterface $productMetadata,
        ConfigAffirm $configAffirm,
        AffirmLoggerInterface $logger,
        ConfirmUrlSignature $confirmUrlSignature
    ) {
        $this->logger = $logger;
        $this->confirmUrlSignature = $confirmUrlSignature;
        $this->config = $config;
        $this->urlBuilder = $urlInterface;
        $this->checkoutSession = $checkoutSession;
        $this->productMetadata = $productMetadata;
        $this->affirmConfig = $configAffirm;
    }

    /**
     * Confirm URL params. Besides _secure, carry the quote id and a signature so the
     * confirm action can recover the quote if the session cookie is not sent back by
     * Affirm's cross-site POST (SameSite=Lax/Strict). Only a guest quote is named: recovery
     * refuses a customer's, who must come back with their own session. Only a redirect return is cross-site, so the
     * plain URL is used in modal mode.
     *
     * @param \Magento\Quote\Model\Quote|null $quote The quote of the checkout; the session's quote when not given
     * @return array
     */
    public function getConfirmUrlParams($quote = null)
    {
        $params = ['_secure' => true];
        if (!$this->returnsByRedirect()) {
            return $params;
        }
        if ($quote === null && $this->checkoutSession->getQuoteId()) {
            $quote = $this->checkoutSession->getQuote();
        }
        if (!$quote || !$quote->getId() || $quote->getCustomerId()) {
            return $params;
        }
        $signed = $this->confirmUrlSignature->getParams($quote->getId());
        if ($signed) {
            $params['_query'] = $signed;
        }
        return $params;
    }

    /**
     * Retrieve assoc array of checkout configuration
     *
     * @return array
     */
    public function getConfig()
    {
        $expressActive = $this->isExpressActive();

        return [
            'payment' => [
                self::CODE => [
                    'transactionResults' => [
                        self::SUCCESS => __('Success'),
                        self::FRAUD => __('Fraud')
                    ],
                    'apiKeyPublic' => $this->affirmConfig->getPublicApiKey(),
                    'apiUrl' => $this->affirmConfig->getApiUrl(),
                    'merchant' => [
                        'user_confirmation_url' => $this->urlBuilder
                                ->getUrl('affirm/payment/confirm', $this->getConfirmUrlParams()),
                        'user_cancel_url' => $this->urlBuilder
                                ->getUrl('affirm/payment/cancel', ['_secure' => true]),
                        'user_confirmation_url_action' => 'POST'
                    ],
                    // Signals that the Express button may be shown; the JS adds the express
                    // fields to the merchant block using this callback URL
                    'expressCheckout' => $expressActive,
                    'expressShippingUrl' => $expressActive ? $this->affirmConfig->getExpressShippingUrl() : null,
                    'config' => [
                        'financial_product_key' => null
                    ],
                    'script' => $this->affirmConfig->getScript(),
                    'countryCode' => $this->affirmConfig->getCountryCode(),
                    'locale' => $this->affirmConfig->getLocale(),
                    'currency' => $this->affirmConfig->getCurrency(),
                    'redirectUrl' => $this->urlBuilder->getUrl('affirm/checkout/start', ['_secure' => true]),
                    'afterAffirmConf' => $this->config->getValue('after_affirm_conf'),
                    'logoSrc' => $this->config->getValue('icon'),
                    'info' => $this->config->getValue('info'),
                    'visibleType' => $this->config->getValue('control') ? true: false,
                    'edu' => $this->affirmConfig->getEdu() ? true : false,
                    'defaultEduDesc' => $this->affirmConfig->getDefaultEduDesc(),
                    'affirmTitle' => $this->affirmConfig->getAffirmTitle()
                ]
            ]
        ];
    }

    /**
     * Whether Affirm sends the shopper back by a cross-site redirect, as opposed to the modal
     *
     * @return bool
     */
    private function returnsByRedirect()
    {
        return $this->affirmConfig->getCheckoutFlowType() === CheckoutFlowType::CHECKOUT_FLOW_REDIRECT;
    }

    /**
     * Whether Express Checkout is active. Fails closed: if the check cannot be made, Express is treated as off
     * so the standard checkout config is still built.
     *
     * @return bool
     */
    private function isExpressActive()
    {
        try {
            return (bool)$this->affirmConfig->isExpressCheckoutActive();
        } catch (\Throwable $e) {
            $this->logger->error('Affirm express checkout state could not be read', ['exception' => $e->getMessage()]);
            return false;
        }
    }
}

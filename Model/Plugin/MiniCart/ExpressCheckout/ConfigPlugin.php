<?php

namespace Astound\Affirm\Model\Plugin\MiniCart\ExpressCheckout;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Exposes what the minicart Express Checkout button needs as window.checkout.affirmExpress.
 * The minicart is rendered outside the checkout page, so window.checkoutConfig is not available there.
 * Nothing is added unless Express Checkout is active, so the standard minicart config is unchanged.
 */
class ConfigPlugin
{
    /** Class of the element Affirm's promo script fills with the "as low as" message */
    private const PROMO_CLASS = 'affirm-as-low-as';

    /** @var Config */
    private $affirmConfig;

    /** @var ConfigProvider */
    private $configProvider;

    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var Logger */
    private $logger;

    public function __construct(
        Config $affirmConfig,
        ConfigProvider $configProvider,
        StoreManagerInterface $storeManager,
        Logger $logger
    ) {
        $this->logger = $logger;
        $this->affirmConfig = $affirmConfig;
        $this->configProvider = $configProvider;
        $this->storeManager = $storeManager;
    }

    /**
     * @param \Magento\Checkout\Block\Cart\Sidebar $subject
     * @param array $result
     * @return array
     */
    public function afterGetConfig(\Magento\Checkout\Block\Cart\Sidebar $subject, array $result)
    {
        $minicartActive = $this->affirmConfig->isExpressCheckoutMinicartActive();
        $cartActive = $this->affirmConfig->isExpressCheckoutCartActive();
        if (!$minicartActive && !$cartActive) {
            return $result;
        }
        // This runs on every storefront page. If the Express config cannot be built, the minicart and cart must
        // still render, so skip the button instead of failing the page.
        try {
            $gateway = $this->configProvider->getConfig()['payment'][ConfigProvider::CODE];
            $layout = (string)$this->affirmConfig->getExpressCheckoutMinicartLayout();
            $cartLayout = (string)$this->affirmConfig->getExpressCheckoutCartLayout();
            $result['affirmExpress'] = [
                'storeCode' => $this->storeManager->getStore()->getCode(),
                'publicApiKey' => $gateway['apiKeyPublic'],
                'script' => $gateway['script'],
                'locale' => $gateway['locale'],
                'countryCode' => $gateway['countryCode'],
                // Standard merchant block plus the Express-only fields
                'merchant' => array_merge($gateway['merchant'], [
                    'checkout_variant' => 'express',
                    'shipping_and_totals_callback_url' => $gateway['expressShippingUrl']
                ]),
                'minicartActive' => $minicartActive,
                'cartActive' => $cartActive,
                'layout' => $layout,
                // Affirm's promo message needs the SDK on the page. The markup decides, not the style: custom
                // markup can add the message under any style, or take it out of the "As low as" one.
                'promo' => ($minicartActive && $this->hasPromo($layout))
                    || ($cartActive && $this->hasPromo($cartLayout)),
                'cartLayout' => $cartLayout
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Affirm express config could not be built', ['exception' => $e->getMessage()]);
        }
        return $result;
    }

    /**
     * @param string $layout
     * @return bool
     */
    private function hasPromo($layout)
    {
        return stripos($layout, self::PROMO_CLASS) !== false;
    }
}

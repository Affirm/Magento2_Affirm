<?php

namespace Astound\Affirm\Model\Express;

use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Store\Model\StoreManagerInterface;

/**
 * What an Express Checkout button needs on the storefront, one set for the minicart and one for the cart page.
 * Each button is configured on its own, so the cart page button does not depend on the minicart being rendered.
 * A set is empty when its button is off, so nothing is added to a page that has no such button.
 */
class ButtonConfig
{
    /** Class of the element Affirm's promo script fills with the "as low as" message */
    private const PROMO_CLASS = 'affirm-as-low-as';

    /** @var Config */
    private $affirmConfig;

    /** @var ConfigProvider */
    private $configProvider;

    /** @var StoreManagerInterface */
    private $storeManager;

    /**
     * @param Config $affirmConfig
     * @param ConfigProvider $configProvider
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        Config $affirmConfig,
        ConfigProvider $configProvider,
        StoreManagerInterface $storeManager
    ) {
        $this->affirmConfig = $affirmConfig;
        $this->configProvider = $configProvider;
        $this->storeManager = $storeManager;
    }

    /**
     * Config of the minicart button; empty when it is off
     *
     * @return array
     * @throws \Throwable when the config cannot be built
     */
    public function getMinicartConfig()
    {
        if (!$this->affirmConfig->isExpressCheckoutMinicartActive()) {
            return [];
        }
        $layout = (string)$this->affirmConfig->getExpressCheckoutMinicartLayout();

        return $this->getCommonConfig($this->withPlainConfirmUrl($this->getGatewayConfig())) + [
            'minicartActive' => true,
            'layout' => $layout,
            'promo' => $this->hasPromo($layout)
        ];
    }

    /**
     * Config of the cart page button; empty when it is off
     *
     * @return array
     * @throws \Throwable when the config cannot be built
     */
    public function getCartConfig()
    {
        if (!$this->affirmConfig->isExpressCheckoutCartActive()) {
            return [];
        }
        $layout = (string)$this->affirmConfig->getExpressCheckoutCartLayout();

        // The cart page is never served from the full page cache, so only here may the URL carry this session's quote.
        // Whether it does depends on Checkout Flow Type: only a redirect return carries the quote
        return $this->getCommonConfig($this->getGatewayConfig()) + [
            'cartActive' => true,
            'cartLayout' => $layout,
            'promo' => $this->hasPromo($layout)
        ];
    }

    /**
     * Config of the product page button, beside Add to Cart; empty when it is off. Its markup is the "Product Page
     * layout" setting (the default of the selected style when empty).
     *
     * @return array
     * @throws \Throwable when the config cannot be built
     */
    public function getPdpConfig()
    {
        if (!$this->affirmConfig->isExpressCheckoutPdpActive()) {
            return [];
        }

        $layout = (string)$this->affirmConfig->getExpressCheckoutPdpLayout();

        return $this->getCommonConfig($this->withPlainConfirmUrl($this->getGatewayConfig())) + [
            'pdpActive' => true,
            'pdpLayout' => $layout,
            'promo' => $this->hasPromo($layout)
        ];
    }

    /**
     * The gateway's config, whose confirm URL carries the quote id and signature of the current session
     *
     * @return array
     */
    private function getGatewayConfig()
    {
        return $this->configProvider->getConfig()['payment'][ConfigProvider::CODE];
    }

    /**
     * @param array $gateway The gateway's config: with the plain confirm URL for any button that can be rendered
     *                       into a page cached for all visitors (minicart, product page), the full one only where
     *                       the page is private to the session
     * @return array
     */
    private function getCommonConfig(array $gateway)
    {
        return [
            'storeCode' => $this->storeManager->getStore()->getCode(),
            'publicApiKey' => $gateway['apiKeyPublic'],
            'script' => $gateway['script'],
            'locale' => $gateway['locale'],
            'countryCode' => $gateway['countryCode'],
            // Standard merchant block plus the Express-only fields
            'merchant' => array_merge($gateway['merchant'], [
                'checkout_variant' => 'express',
                'shipping_and_totals_callback_url' => $gateway['expressShippingUrl']
            ])
        ];
    }

    /**
     * A copy of the gateway config whose confirm URL has no quote id or signature. The product page is cached for
     * everyone, and so is the minicart (it is on every page), so their URL must not carry this visitor's quote.
     *
     * @param array $config
     * @return array
     */
    private function withPlainConfirmUrl(array $config)
    {
        if (isset($config['merchant']['user_confirmation_url'])) {
            $config['merchant']['user_confirmation_url'] = strtok($config['merchant']['user_confirmation_url'], '?');
        }

        return $config;
    }

    /**
     * Affirm's promo message needs the SDK on the page. The markup decides, not the style: custom markup can add
     * the message under any style, or take it out of the "As low as" one.
     *
     * @param string $layout
     * @return bool
     */
    private function hasPromo($layout)
    {
        return stripos($layout, self::PROMO_CLASS) !== false;
    }
}

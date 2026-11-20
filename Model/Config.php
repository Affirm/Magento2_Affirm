<?php
/**
 *
 *  * BSD 3-Clause License
 *  *
 *  * Copyright (c) 2018, Affirm
 *  * All rights reserved.
 *  *
 *  * Redistribution and use in source and binary forms, with or without
 *  * modification, are permitted provided that the following conditions are met:
 *  *
 *  *  Redistributions of source code must retain the above copyright notice, this
 *  *   list of conditions and the following disclaimer.
 *  *
 *  *  Redistributions in binary form must reproduce the above copyright notice,
 *  *   this list of conditions and the following disclaimer in the documentation
 *  *   and/or other materials provided with the distribution.
 *  *
 *  *  Neither the name of the copyright holder nor the names of its
 *  *   contributors may be used to endorse or promote products derived from
 *  *   this software without specific prior written permission.
 *  *
 *  * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 *  * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 *  * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 *  * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 *  * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 *  * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 *  * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 *  * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 *  * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 *  * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 *
 */

namespace Astound\Affirm\Model;

use Astound\Affirm\Model\Config\Backend\Url;
use Magento\Payment\Model\Method\ConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Locale\Resolver;
use Magento\Directory\Model\Currency;
use Magento\Tax\Model\Config as TaxConfig;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Model\Entity\Attribute\Source\FinancingProgramType;
use Astound\Affirm\Model\Config\Backend\CartLayout;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Astound\Affirm\Model\Config\Backend\PDPLayout;

/**
 * Config class
 *
 * @package Astound\Affirm\Model
 */
class Config implements ConfigInterface
{
    /**#@+
     * Define constants
     */
    const KEY_ACTIVE = 'active';
    const KEY_MODE = 'mode';
    const KEY_PUBLIC_KEY_SANDBOX = 'public_api_key_sandbox';
    const KEY_PRIVATE_KEY_SANDBOX = 'private_api_key_sandbox';
    const KEY_PUBLIC_KEY_PRODUCTION = 'public_api_key_production';
    const KEY_PRIVATE_KEY_PRODUCTION = 'private_api_key_production';
    const KEY_PUBLIC_KEY_SANDBOX_CA = 'public_api_key_sandbox_ca';
    const KEY_PRIVATE_KEY_SANDBOX_CA = 'private_api_key_sandbox_ca';
    const KEY_PUBLIC_KEY_PRODUCTION_CA = 'public_api_key_production_ca';
    const KEY_PRIVATE_KEY_PRODUCTION_CA = 'private_api_key_production_ca';
    const KEY_MINIMUM_ORDER_TOTAL = 'minimum_order_total';
    const KEY_MAXIMUM_ORDER_TOTAL = 'maximum_order_total';
    const KEY_SORT_ORDER = 'sort_order';
    const KEY_API_URL_OVERRIDE = 'api_url_override';
    const KEY_JS_URL_OVERRIDE = 'js_url_override';
    const API_URL_SANDBOX = 'https://api.global.sandbox.affirm.com';
    const API_URL_PRODUCTION = 'https://api.global.affirm.com';
    const JS_URL_SANDBOX = 'https://cdn1-sandbox.affirm.com/js/v2/affirm.js';
    const JS_URL_PRODUCTION = 'https://cdn1.affirm.com/js/v2/affirm.js';
    const API_URL_STAGE = 'https://sandbox.affirm-stage.com';
    const JS_URL_STAGE = 'https://cdn1.sandbox.affirm-stage.com/js/v2/affirm.js';
    const DOMAIN_STAGE = 'sandbox.affirm-stage.com';
    const API_URL_STAGE_LIVE = 'https://api.affirm-stage.com';
    const JS_URL_STAGE_LIVE = 'https://cdn1.affirm-stage.com/js/v2/affirm.js';
    const DOMAIN_STAGE_LIVE = 'affirm-stage.com';
    const METHOD_BML = 'affirm_promo';
    const KEY_ASLOWAS = 'affirm_aslowas';
    const KEY_MFP = 'affirm_mfp';
    const VALID_CURRENCIES = array('USD', 'CAD');
    const ACCEPTED_LOCALES = array('en_CA', 'fr_CA', 'en_US');
    const COUNTRY_CODE_USA = 'USA';
    const COUNTRY_CODE_CAN = 'CAN';
    const CURRENCY_CODE_USD = 'USD';
    const CURRENCY_CODE_CAD = 'CAD';
    const LOCALE_EN_CA = 'en_CA';
    const LOCALE_FR_CA = 'fr_CA';
    const LOCALE_EN_US = 'en_US';
    const SUFFIX_CANADA = '_ca';
    const KEY_ASLOWAS_DEVELOPER = 'affirm_aslowas_developer';
    const KEY_PIXEL = 'affirm_pixel';
    const PARTIAL_CAPTURE_COUNTRIES = ['USA', 'CAN'];
    /**#@-*/

    /**
     * Website Id
     *
     * @var int
     */
    public $websiteId;

    /**
     * Payment code
     *
     * @var string
     */
    public $methodCode = 'affirm_gateway';

    /**
     * Scope configuration object
     *
     * @var ScopeConfigInterface
     */
    public $scopeConfig;

    /**
     * Current store id
     *
     * @var int
     */
    public $storeId;

    /**
     * @var AffirmLoggerInterface
     */
    private $logger;

    /**
     * Whether the invalid Express URL warning was already logged in this request
     *
     * @var bool
     */
    private $expressUrlWarningLogged = false;

    /**
     * Store manager object
     *
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    public $storeManager;

    /**
     * Store locale resolver
     *
     * @var \Magento\Framework\Locale\Resolver
     */
    public $_store;

    /**
     * Path pattern
     *
     * @var string
     */
    public $pathPattern;

    /**
     * Currency
     *
     * @var \Magento\Directory\Model\Currency
     */
    public $currency;

    /**
     * Permissions to config fields
     *
     * @var array
     */
    public $affirmSharedConfigFields = [
        'active' => true,
        'mode' => true,
        'public_key_production' => true,
        'private_key_production' => true,
        'maximum_order_total' => true,
        'minimum_order_total' => true,
        'api_url_production' => true,
        'api_url_sandbox' => true
    ];

    /**
     * Tax config
     *
     * @var \Magento\Tax\Model\Config
     */
    public $taxConfig;

    /**
     * Inject scope and store manager object
     *
     * @param ScopeConfigInterface  $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param Resolver              $store
     * @param Currency              $currency
     * @param TaxConfig             $taxConfig
     * @param AffirmLoggerInterface                $logger
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        Resolver $store,
        Currency $currency,
        TaxConfig $taxConfig,
        AffirmLoggerInterface $logger
    )
    {
        $this->logger = $logger;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->_store = $store;
        $this->currency = $currency;
        $this->taxConfig = $taxConfig;
    }

    /**
     * Get config data
     *
     * @param        $field
     * @param null   $id
     * @param string $scope
     * @return mixed
     */
    public function getConfigData($field, $id = null, $scope = ScopeInterface::SCOPE_STORE)
    {
        if ($this->methodCode) {
            $path = 'payment/' . $this->methodCode . '/' . $field;
            $res = $this->scopeConfig->getValue($path, $scope, $id);
            return $res;
        }
        return false;
    }

    /**
     * Is base currency valid
     *
     * @return bool
     */
    public function isCurrencyValid()
    {
        $currentCurrency = $this->storeManager->getStore()
            ->getBaseCurrencyCode();
        return in_array($currentCurrency, self::VALID_CURRENCIES);
    }

    /**
     * Is current currency USD
     *
     * @return bool
     */
    public function isCurrentStoreCurrencyUSD()
    {
        $currentCurrency = $this->storeManager->getStore()
            ->getCurrentCurrencyCode();
        return $currentCurrency == self::CURRENCY_CODE_USD;
    }

    /**
     * Get USD currency rate for current currency
     *
     * @return bool
     */
    public function getUSDCurrencyRate()
    {
        $currentStore = $this->getCurrentStore();
        $currencyCode = $currentStore->getCurrentCurrencyCode();
        $rate = $this->currency->getCurrencyRates(self::CURRENCY_CODE_USD, $currencyCode);
        return isset($rate[$currencyCode]) ? $rate[$currencyCode] : false;
    }

    /**
     * Get current store
     *
     * @return \Magento\Store\Api\Data\StoreInterface
     */
    public function getCurrentStore()
    {
        return $this->storeManager->getStore();
    }

    /**
     * Set store id
     *
     * @param int $storeId
     * @return $this
     */
    public function setStoreId($storeId)
    {
        $this->storeId = $storeId;
        return $this;
    }

    /**
     * Get current store id
     *
     * @return int
     */
    public function getCurrentStoreId()
    {
        return $this->storeManager->getStore()->getId();
    }


    /**
     * Get payment method environment mode
     *
     * @return mixed
     */
    public function getMode()
    {
        $storeId = $this->getCurrentStoreId();
        return $this->getValue(self::KEY_MODE, $storeId);
    }

    /**
     * Return private api key
     *
     * @return mixed
     */
    public function getPrivateApiKey()
    {
        return $this->getPrivateApiKeyForCurrency($this->storeManager->getStore()->getCurrentCurrencyCode());
    }

    /**
     * Return the private api key of the region a currency belongs to (US, or CA for CAD).
     *
     * For a request that has no shopper session, such as Affirm's server-to-server callbacks, where the store's
     * current currency is only its default and says nothing about the checkout.
     *
     * @param string $currencyCode
     * @return mixed
     */
    public function getPrivateApiKeyForCurrency($currencyCode)
    {
        $storeId = $this->getCurrentStoreId();
        $region_suffix = $this->getApiKeyNameByCurrency($currencyCode);
        return $this->getValue(
            'private_api_key_' . self::resolveEnvironment($this->getMode()) . $region_suffix,
            $storeId
        );
    }

    /**
     * Return public api key
     *
     * @return mixed
     */
    public function getPublicApiKey()
    {
        $storeId = $this->getCurrentStoreId();
        $currentCurrency = $this->storeManager->getStore()
            ->getCurrentCurrencyCode();
        $region_suffix = $this->getApiKeyNameByCurrency($currentCurrency);
        return $this->getValue(
            'public_api_key_' . self::resolveEnvironment($this->getMode()) . $region_suffix,
            $storeId
        );
    }

    /**
     * Normalize a configured mode to one of sandbox, stage, stage_live or production (anything else is production)
     *
     * @param string|null $mode
     * @return string
     */
    public static function resolveEnvironment($mode)
    {
        return in_array($mode, [
            Credential::ACCOUNT_MODE_SANDBOX,
            Credential::ACCOUNT_MODE_STAGE,
            Credential::ACCOUNT_MODE_STAGE_LIVE,
        ], true)
            ? $mode
            : Credential::ACCOUNT_MODE_PRODUCTION;
    }

    /**
     * Affirm API base URL for a configured mode
     *
     * @param string|null $mode
     * @return string
     */
    public static function getApiUrlForMode($mode)
    {
        switch (self::resolveEnvironment($mode)) {
            case Credential::ACCOUNT_MODE_SANDBOX:
                return self::API_URL_SANDBOX;
            case Credential::ACCOUNT_MODE_STAGE:
                return self::API_URL_STAGE;
            case Credential::ACCOUNT_MODE_STAGE_LIVE:
                return self::API_URL_STAGE_LIVE;
            default:
                return self::API_URL_PRODUCTION;
        }
    }

    /**
     * Retrieve api url for the configured mode
     *
     * @return mixed
     */
    public function getApiUrl()
    {
        return self::resolveApiUrl(
            $this->getMode(),
            $this->getValue(self::KEY_API_URL_OVERRIDE, $this->getCurrentStoreId())
        );
    }

    /**
     * The API host for a mode. A configured override is used in any mode but production, and only when it is an
     * https URL (a value that bypassed the admin validation is ignored), so production traffic, with its API keys,
     * always goes to Affirm. The override is returned without a trailing slash, so a path can be appended to it.
     *
     * @param string $mode
     * @param mixed $override
     * @return string
     */
    public static function resolveApiUrl($mode, $override)
    {
        $override = self::usableOverride($override);
        if ($override !== '' && self::resolveEnvironment($mode) !== Credential::ACCOUNT_MODE_PRODUCTION) {
            return rtrim($override, '/');
        }
        return self::getApiUrlForMode($mode);
    }

    /**
     * The affirm.js URL for a mode; the override follows the same rules as for the API host.
     *
     * @param string $mode
     * @param mixed $override
     * @return string
     */
    public static function resolveScript($mode, $override)
    {
        $override = self::usableOverride($override);
        if ($override !== '' && self::resolveEnvironment($mode) !== Credential::ACCOUNT_MODE_PRODUCTION) {
            return $override;
        }
        return self::getScriptForMode($mode);
    }

    /**
     * The trimmed override when it is a valid https URL, otherwise an empty string
     *
     * @param mixed $override
     * @return string
     */
    private static function usableOverride($override)
    {
        $override = is_string($override) ? trim($override) : '';
        return Url::isValidHttpsUrl($override) ? $override : '';
    }

    /**
     * Get script uri
     *
     * @return string
     */
    public function getScript()
    {
        return self::resolveScript(
            $this->getMode(),
            $this->getValue(self::KEY_JS_URL_OVERRIDE, $this->getCurrentStoreId())
        );
    }

    /**
     * affirm.js URL for a configured mode
     *
     * @param string|null $mode
     * @return string
     */
    public static function getScriptForMode($mode)
    {
        switch (self::resolveEnvironment($mode)) {
            case Credential::ACCOUNT_MODE_SANDBOX:
                return self::JS_URL_SANDBOX;
            case Credential::ACCOUNT_MODE_STAGE:
                return self::JS_URL_STAGE;
            case Credential::ACCOUNT_MODE_STAGE_LIVE:
                return self::JS_URL_STAGE_LIVE;
            default:
                return self::JS_URL_PRODUCTION;
        }
    }

    /**
     * Get inline checkout edu modal (US only)
     *
     * @return bool
     */
    public function getEdu()
    {
        return ($this->getConfigData('edu') && $this->getCountryCode() == self::COUNTRY_CODE_USA);
    }

    /**
     * Get Affirm title
     *
     * @return string
     */
    public function getAffirmTitle()
    {
        return $this->getEdu() ? __('Place Order') : __('Continue with Affirm');
    }

    /**
     * Get default edu description
     *
     * @return string
     */
    public function getDefaultEduDesc()
    {
        return __('You will be redirected to Affirm to securely complete your purchase. Just fill out a few pieces of basic information and get a real-time decision. Checking your eligibility won\'t affect your credit score.');
    }

    public function getCountryCode()
    {
        $currency = $this->getCurrency();
        if ($currency == self::CURRENCY_CODE_CAD) {
            return self::COUNTRY_CODE_CAN;
        } else {
            return self::COUNTRY_CODE_USA;
        }
    }

    public function getLocale()
    {
        $currency = $this->getCurrency();
        if ($currency == self::CURRENCY_CODE_CAD) {
            $currentLocale = $this->_store->getLocale();
            if (in_array($currentLocale, preg_grep('/(_CA)$/', self::ACCEPTED_LOCALES))) {
                return $currentLocale;
            }
            return self::LOCALE_EN_CA;
        } else {
            return self::LOCALE_EN_US;
        }
    }

    public function getCurrency()
    {
        $currentStore = $this->getCurrentStore();
        return $currentStore->getCurrentCurrencyCode();
    }

    /**
     * Get Display option from stored config
     *
     * @param string $section
     * @return mixed
     */
    public function getBmlDisplay($section)
    {
        $display = $this->scopeConfig->getValue(
            'affirm/' . self::METHOD_BML . '_' . $section . '/' . 'display',
            ScopeInterface::SCOPE_WEBSITE
        );
        return $display ? $display : 0;
    }

    /**
     * Get html container info
     *
     * @param $section
     * @return int|mixed
     */
    public function getHtmlContainer($section)
    {
        $container = $this->scopeConfig->getValue(
            'affirm/' . 'affirm_developer' . '/' . $section . '_container',
            ScopeInterface::SCOPE_WEBSITE
        );
        return $container ? $container : 0;
    }

    /**
     * Get Bml position
     *
     * @param $section
     * @return int|mixed
     */
    public function getBmlPosition($section)
    {
        $position = $this->scopeConfig->getValue(
            'affirm/' . self::METHOD_BML . '_' . $section . '/' . 'position',
            ScopeInterface::SCOPE_WEBSITE
        );
        return $position ? $position : 0;
    }

    /**
     * Get Bml size
     *
     * @param $section
     * @return int|mixed
     */
    public function getBmlSize($section)
    {
        $size = $this->scopeConfig->getValue(
            'affirm/' . self::METHOD_BML . '_' . $section . '/' . 'size',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getWebsiteId()
        );
        return $size ? $size : 0;
    }

    /**
     * Get ALA placement
     *
     * @return int|mixed
     */
    public function getAlaPlacement()
    {
        $placement = $this->scopeConfig->getValue(
            'affirm/'. self::KEY_ASLOWAS_DEVELOPER .'/placement',
            ScopeInterface::SCOPE_WEBSITE
        );
        return $placement ? $placement : 0;
    }

    /**
     * Get current website id
     *
     * @return int
     */
    public function getCurrentWebsiteId()
    {
        return $this->storeManager->getStore()->getWebsiteId();
    }

    /**
     * Is disabled for backordered items flag
     *
     * @return bool
     */
    public function isDisabledForBackorderedItems()
    {
        return (bool)$this->getConfigData('disable_for_backordered_items');
    }

    /**
     * Aslow as activation flag
     * 
     * @param string $position
     * @return int|mixed
     */
    public function isAsLowAsEnabled($position)
    {
        $flag = $this->scopeConfig->getValue(
            'affirm/' . self::KEY_ASLOWAS . '/' . 'enabled_' . $position,
            ScopeInterface::SCOPE_WEBSITE
        );

        return $flag ? $flag : 0;
    }

    /**
     * Get As Low As apr
     *
     * @return int
     */
    public function getAsLowAsApr()
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_ASLOWAS . '/' . 'apr_value', ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * Get config data about saved in admin config month data.
     *
     * @return int
     */
    public function getAsLowAsMonths()
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_ASLOWAS . '/' . 'month', ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * Get config data about saved affirm logo.
     *
     * @return mixed|string
     */
    public function getAsLowAsLogo()
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_ASLOWAS . '/' . 'logo', ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * Get config data "Minimum amount for displaying the monthly payment pricing".
     *
     * @return float
     */
    public function getAsLowAsMinMpp()
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_ASLOWAS . '/' . 'min_mpp', ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * Get AsLowAs config value
     *
     * @return float
     */
    public function getAsLowAsValue($key)
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_ASLOWAS . '/' . $key, ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**Get mfp config value
     *
     * @param string $key
     * @return mixed
     */
    public function getMfpValue($key)
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_MFP . '/' . $key, ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**Get pixel config value
     *
     * @param string $key
     * @return mixed
     */
    public function getPixelValue($key)
    {
        return $this->scopeConfig->getValue(
            'affirm/' . self::KEY_PIXEL . '/' . $key, ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * Returns payment configuration value
     *
     * @param string $key
     * @param null   $storeId
     * @return mixed
     */
    public function getValue($key, $storeId = null)
    {
        $underscored = strtolower(preg_replace('/(.)([A-Z])/', "$1_$2", $key));
        $path = $this->_getSpecificConfigPath($underscored);
        $storeScope = $storeId !== null ? ScopeInterface::SCOPE_STORE : ScopeInterface::SCOPE_WEBSITE;
        if ($path !== null) {
            $value = $this->scopeConfig->getValue(
                $path,
                $storeScope,
                $storeId
            );
            return $value;
        }
        return false;
    }

    /**
     * Sets method code
     *
     * @param string $methodCode
     * @return void
     */
    public function setMethodCode($methodCode)
    {
        $this->methodCode = $methodCode;
    }

    /**
     * Sets path pattern
     *
     * @param string $pathPattern
     * @return void
     */
    public function setPathPattern($pathPattern)
    {
        $this->pathPattern = $pathPattern;
    }

    /**
     * Map any supported payment method into a config path by specified field name
     *
     * @param string $fieldName
     * @return string|null
     */
    public function _getSpecificConfigPath($fieldName)
    {
        if ($this->pathPattern) {
            return sprintf($this->pathPattern, $this->methodCode, $fieldName);
        }

        return "payment/{$this->methodCode}/{$fieldName}";
    }

    /**
     * Set website id
     *
     * @param $websiteId
     */
    public function setWebsiteId($websiteId)
    {
        $this->websiteId = $websiteId;
    }

    /**
     * Get website id
     *
     * @return int
     */
    public function getWebsiteId()
    {
        return $this->websiteId;
    }

    /**
     * Get all As Low As config
     *
     * @return array
     */
    public function getAllAsLowAsConfig()
    {
        return [
            'asLowAsActiveMiniCart' => $this->getConfigData('active') && $this->isAslowasEnabled('mcc') &&
                $this->isCurrencyValid(),
            'apr' => $this->getAsLowAsApr(),
            'months' => $this->getAsLowAsMonths(),
            'logo' => $this->getAsLowAsLogo(),
            'script' => $this->getScript(),
            'public_api_key' => $this->getPublicApiKey(),
            'min_order_total' => $this->getConfigData('min_order_total'),
            'max_order_total' => $this->getConfigData('max_order_total'),
            'currency_rate' => !$this->isCurrentStoreCurrencyUSD() ? $this->getUSDCurrencyRate() : null,
            'display_cart_subtotal_incl_tax' => (int)$this->taxConfig->displayCartSubtotalInclTax(),
            'display_cart_subtotal_excl_tax' => (int)$this->taxConfig->displayCartSubtotalExclTax(),
            'edu' => $this->getEdu(),
            'defaultEduDesc' => $this->getDefaultEduDesc(),
            'affirmTitle' => $this->getAffirmTitle(),
            'locale' => $this->getLocale(),
            'country_code' => $this->getCountryCode(),
            'currency' => $this->getCurrency(),
        ];
    }

    /**
     * Get assets url
     *
     * @return string
     */
    public function getAffirmAssetsUrl()
    {
        $prefix = "cdn-assets";
        $domain = "affirm.com";       
        $assetPath = "images/banners/";

        if ($this->getLocale() == SELF::LOCALE_FR_CA ) {
            $assetPath = "images/banners/fr/AFFIRM-DSP-B-";
        }

        return 'https://' . $prefix . '.' . $domain . '/' . $assetPath ;
    }

    /**
     * Get checkout flow type
     *
     * Lowercased because affirm.js only accepts 'modal', 'popup' or 'redirect' as the widget mode and throws on anything
     * else (for example the 'Modal' the extension used to ship as its default), which silently breaks the checkout.
     *
     * @return mixed
     */
    public function getCheckoutFlowType()
    {
        $flowType = $this->getConfigData('checkout_flow_type');

        return is_string($flowType) ? strtolower(trim($flowType)) : $flowType;
    }

    /**
     * HTTP method with which Affirm returns the shopper to the confirm URL
     *
     * The redirect flow comes back from affirm.com, a cross-site navigation: a POST would not carry a SameSite=Lax
     * session cookie, a top-level GET does, so the shopper keeps their own session and quote. The modal flow posts
     * from the store's own page, so it keeps POST and the token stays out of the URL.
     *
     * @return string
     */
    public function getConfirmUrlAction()
    {
        return $this->getCheckoutFlowType() === CheckoutFlowType::CHECKOUT_FLOW_REDIRECT ? 'GET' : 'POST';
    }

    /**
     * Website id of the current store, so Express settings are read from an explicit scope
     *
     * @return int
     */
    private function getExpressWebsiteId()
    {
        return (int)$this->storeManager->getStore()->getWebsiteId();
    }

    /**
     * Whether Express Checkout is enabled for the current website scope
     *
     * @return bool
     */
    public function isExpressCheckoutEnabled()
    {
        return (bool)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/enable_express_checkout',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        );
    }

    /**
     * Shipping & Totals callback URL for Express Checkout. The default comes from config.xml and the admin
     * backend model validates saved values; this only guards values that bypass it (https only, empty if invalid)
     *
     * @return string
     */
    public function getExpressShippingUrl()
    {
        $url = trim((string)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/shipping_and_total_callback_url',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ));
        return stripos($url, 'https://') === 0 ? $url : '';
    }

    /**
     * Express Checkout is only active when enabled and a valid callback URL is configured
     *
     * @return bool
     */
    public function isExpressCheckoutActive()
    {
        if (!$this->isExpressCheckoutEnabled()) {
            return false;
        }
        if ($this->getExpressShippingUrl() === '') {
            $this->logInvalidExpressUrl();
            return false;
        }
        return true;
    }

    /**
     * Warn (once per request) that Express is enabled but disabled at runtime by an unusable callback URL
     *
     * @return void
     */
    private function logInvalidExpressUrl()
    {
        if ($this->expressUrlWarningLogged) {
            return;
        }
        $this->expressUrlWarningLogged = true;
        $this->logger->warning(
            'Affirm Express Checkout is enabled but hidden: the Shipping & Totals callback URL is empty or not https.',
            [
                'website_id' => $this->getExpressWebsiteId(),
                'configured_url' => (string)$this->scopeConfig->getValue(
                    'payment/affirm_gateway/express_checkout/shipping_and_total_callback_url',
                    ScopeInterface::SCOPE_WEBSITE,
                    $this->getExpressWebsiteId()
                )
            ]
        );
    }

    /**
     * Whether the Express Checkout button is shown in the mini shopping cart
     *
     * @return bool
     */
    public function isExpressCheckoutMinicartActive()
    {
        // Its own setting first: the callback URL check logs a warning, which a page that has no
        // minicart button should not trigger
        return (bool)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/enable_express_checkout_minicart',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ) && $this->isExpressCheckoutActive();
    }

    /**
     * Whether the Express Checkout button is shown on the cart detail page
     *
     * @return bool
     */
    public function isExpressCheckoutCartActive()
    {
        return (bool)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/enable_express_checkout_cart',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ) && $this->isExpressCheckoutActive();
    }

    /**
     * Whether the Express Checkout button is shown on the product page
     *
     * @return bool
     */
    public function isExpressCheckoutPdpActive()
    {
        return (bool)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/enable_express_checkout_pdp',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ) && $this->isExpressCheckoutActive();
    }

    /**
     * Mini Shopping Cart layout markup for the Express Checkout button; falls back to the default when empty.
     *
     * @return string
     */
    public function getExpressCheckoutMinicartLayout()
    {
        $layout = trim((string)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/minicart_layout',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ));

        return $layout !== '' ? $layout : MinicartLayout::getDefaultLayout($this->getExpressCheckoutMinicartStyle());
    }

    /**
     * Look of the Express Checkout button in the mini shopping cart, one of the MinicartLayout::STYLE_* values.
     * An unknown value gives the first style.
     *
     * @return string
     */
    public function getExpressCheckoutMinicartStyle()
    {
        $style = (string)$this->scopeConfig->getValue(
            MinicartLayout::STYLE_PATH,
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        );

        return isset(MinicartLayout::STYLE_FILES[$style]) ? $style : MinicartLayout::STYLE_OR_CONTINUE_WITH;
    }

    /**
     * Shopping Cart layout markup for the Express Checkout button; falls back to the default of the selected
     * style when empty.
     *
     * @return string
     */
    public function getExpressCheckoutCartLayout()
    {
        $layout = trim((string)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/cart_layout',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ));

        return $layout !== '' ? $layout : CartLayout::getDefaultLayout($this->getExpressCheckoutCartStyle());
    }

    /**
     * Look of the Express Checkout button on the cart page, one of the CartLayout::STYLE_* values.
     * An unknown value gives "Check out with".
     *
     * @return string
     */
    public function getExpressCheckoutCartStyle()
    {
        $style = (string)$this->scopeConfig->getValue(
            CartLayout::STYLE_PATH,
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        );

        return isset(CartLayout::STYLE_FILES[$style]) ? $style : CartLayout::STYLE_CHECK_OUT_WITH;
    }

    /**
     * Product Page layout markup for the Express Checkout button; falls back to the default of the selected style
     * when empty.
     *
     * @return string
     */
    public function getExpressCheckoutPdpLayout()
    {
        $layout = trim((string)$this->scopeConfig->getValue(
            'payment/affirm_gateway/express_checkout/pdp_layout',
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        ));

        return $layout !== '' ? $layout : PDPLayout::getDefaultLayout($this->getExpressCheckoutPdpStyle());
    }

    /**
     * Look of the Express Checkout button on the product page, one of the PDPLayout::STYLE_* values.
     * An unknown value gives "Buy now".
     *
     * @return string
     */
    public function getExpressCheckoutPdpStyle()
    {
        $style = (string)$this->scopeConfig->getValue(
            PDPLayout::STYLE_PATH,
            ScopeInterface::SCOPE_WEBSITE,
            $this->getExpressWebsiteId()
        );

        return isset(PDPLayout::STYLE_FILES[$style]) ? $style : PDPLayout::STYLE_BUY_NOW;
    }

    /**
     * Get partial capture (US only)
     *
     * @return bool
     */
    public function getPartialCapture($countryCode = self::COUNTRY_CODE_USA)
    {
        return $this->getConfigData('partial_capture') && in_array($countryCode, self::PARTIAL_CAPTURE_COUNTRIES);
    }

    /**
     * Map currency to API key config suffix name
     *
     * @param string $currency_code
     * @return string
     */
    public function getApiKeyNameByCurrency($currency_code)
    {
        $_suffix = '';
        $currencyCodeToSuffix = array(
            self::CURRENCY_CODE_CAD => self::SUFFIX_CANADA,
            self::CURRENCY_CODE_USD => '',
        );

        if (array_key_exists($currency_code, $currencyCodeToSuffix)) {
            $_suffix = $currencyCodeToSuffix[$currency_code] ?: '';
        }
        return $_suffix;
    }
}

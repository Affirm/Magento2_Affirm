<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Config\Backend\PDPLayout;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ButtonConfigPDPTest extends TestCase
{
    private function buttonConfig(bool $pdpActive, ?string $layout = null, ?array $merchant = null): ButtonConfig
    {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutPdpActive')->willReturn($pdpActive);
        $affirmConfig->method('getExpressCheckoutPdpLayout')->willReturn(
            $layout ?? PDPLayout::getDefaultLayout(PDPLayout::STYLE_BUY_NOW)
        );
        $affirmConfig->method('isExpressCheckoutMinicartActive')->willReturn(true);
        $affirmConfig->method('getExpressCheckoutMinicartLayout')->willReturn('<div></div>');
        $affirmConfig->method('isExpressCheckoutCartActive')->willReturn(true);
        $affirmConfig->method('getExpressCheckoutCartLayout')->willReturn('<div></div>');
        $provider = $this->createMock(ConfigProvider::class);
        $provider->method('getConfig')->willReturn(['payment' => [ConfigProvider::CODE => [
            'apiKeyPublic' => 'pk',
            'script' => 'https://cdn1.affirm.com/js/v2/affirm.js',
            'locale' => 'en_US',
            'countryCode' => 'USA',
            'merchant' => $merchant ?? ['user_cancel_url' => '/cancel'],
            'expressShippingUrl' => 'https://shop.example.com/affirm/express/shippingtotals'
        ]]]);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getCode')->willReturn('default');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new ButtonConfig($affirmConfig, $provider, $storeManager);
    }

    public function testPdpConfigHasWhatTheButtonNeedsAndTheBuyNowMarkup(): void
    {
        $config = $this->buttonConfig(true)->getPdpConfig();

        $this->assertSame('default', $config['storeCode']);
        $this->assertSame('pk', $config['publicApiKey']);
        $this->assertSame('express', $config['merchant']['checkout_variant']);
        $this->assertSame(
            'https://shop.example.com/affirm/express/shippingtotals',
            $config['merchant']['shipping_and_totals_callback_url']
        );
        $this->assertTrue($config['pdpActive']);
        $this->assertStringContainsString('affirm-express-checkout-pdp', $config['pdpLayout']);
        $this->assertStringContainsString('startExpressCheckout', $config['pdpLayout']);
        $this->assertStringContainsString('Buy now with', $config['pdpLayout']);
        $this->assertFalse($config['promo']);
    }

    public function testPdpConfigConfirmUrlHasNoQuoteOfTheVisitor(): void
    {
        $url = 'https://shop.example.com/affirm/payment/confirm/?quote_id=42&quote_sig=abc';
        $config = $this->buttonConfig(true, null, ['user_confirmation_url' => $url])->getPdpConfig();

        // The product page is cached for everyone
        $this->assertSame(
            'https://shop.example.com/affirm/payment/confirm/',
            $config['merchant']['user_confirmation_url']
        );
    }

    public function testMinicartConfigConfirmUrlHasNoQuoteOfTheVisitor(): void
    {
        $url = 'https://shop.example.com/affirm/payment/confirm/?quote_id=42&quote_sig=abc';
        $config = $this->buttonConfig(true, null, ['user_confirmation_url' => $url])->getMinicartConfig();

        // The minicart is in every page, and pages are cached for everyone
        $this->assertSame(
            'https://shop.example.com/affirm/payment/confirm/',
            $config['merchant']['user_confirmation_url']
        );
    }

    public function testCartConfigConfirmUrlHasNoQuoteEitherBecauseTheClickBringsIt(): void
    {
        $url = 'https://shop.example.com/affirm/payment/confirm/?quote_id=42&quote_sig=abc';
        $config = $this->buttonConfig(true, null, ['user_confirmation_url' => $url])->getCartConfig();

        $this->assertSame(
            'https://shop.example.com/affirm/payment/confirm/',
            $config['merchant']['user_confirmation_url']
        );
    }

    public function testPdpConfigUsesTheConfiguredLayout(): void
    {
        $config = $this->buttonConfig(true, '<div>mine</div>')->getPdpConfig();

        $this->assertSame('<div>mine</div>', $config['pdpLayout']);
        $this->assertFalse($config['promo']);
    }

    public function testCustomMarkupWithAffirmsPromoMessageAsksForTheSdk(): void
    {
        $layout = '<div><p class="affirm-as-low-as" data-amount="1"></p></div>';

        $this->assertTrue($this->buttonConfig(true, $layout)->getPdpConfig()['promo']);
    }

    public function testPdpConfigIsEmptyWhenTheButtonIsOff(): void
    {
        $this->assertSame([], $this->buttonConfig(false)->getPdpConfig());
    }
}

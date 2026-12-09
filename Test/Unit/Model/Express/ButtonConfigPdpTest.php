<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Config\Backend\CartLayout;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ButtonConfigPdpTest extends TestCase
{
    private function buttonConfig(bool $pdpActive, string $cartLayout = '<div>cart layout</div>'): ButtonConfig
    {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutPdpActive')->willReturn($pdpActive);
        $affirmConfig->method('getExpressCheckoutCartLayout')->willReturn($cartLayout);
        $provider = $this->createMock(ConfigProvider::class);
        $provider->method('getConfig')->willReturn(['payment' => [ConfigProvider::CODE => [
            'apiKeyPublic' => 'pk',
            'script' => 'https://cdn1.affirm.com/js/v2/affirm.js',
            'locale' => 'en_US',
            'countryCode' => 'USA',
            'merchant' => ['user_cancel_url' => '/cancel'],
            'expressShippingUrl' => 'https://shop.example.com/affirm/express/shippingtotals'
        ]]]);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getCode')->willReturn('default');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new ButtonConfig($affirmConfig, $provider, $storeManager);
    }

    public function testPdpConfigHasWhatTheButtonNeedsAndUsesTheCartLayout(): void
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
        $this->assertSame('<div>cart layout</div>', $config['pdpLayout']);
        $this->assertFalse($config['promo']);
    }

    public function testPdpConfigIsEmptyWhenTheButtonIsOff(): void
    {
        $this->assertSame([], $this->buttonConfig(false)->getPdpConfig());
    }

    public function testPdpConfigAsksForThePromoMessageWhenTheCartMarkupHasIt(): void
    {
        $layout = CartLayout::getDefaultLayout(CartLayout::STYLE_AS_LOW_AS);

        $this->assertTrue($this->buttonConfig(true, $layout)->getPdpConfig()['promo']);
    }
}

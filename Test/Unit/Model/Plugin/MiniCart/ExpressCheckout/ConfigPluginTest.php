<?php
namespace Astound\Affirm\Test\Unit\Model\Plugin\MiniCart\ExpressCheckout;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Config\Backend\CartLayout;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Astound\Affirm\Model\Plugin\MiniCart\ExpressCheckout\ConfigPlugin;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Checkout\Block\Cart\Sidebar;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ConfigPluginTest extends TestCase
{
    private function applyPlugin(
        bool $active,
        array $result,
        bool $cartActive = false,
        ?\Throwable $providerFailure = null,
        ?Logger $logger = null,
        string $style = MinicartLayout::STYLE_OR_CONTINUE_WITH,
        string $cartStyle = CartLayout::STYLE_CHECK_OUT_WITH
    ): array {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutMinicartActive')->willReturn($active);
        $affirmConfig->method('isExpressCheckoutCartActive')->willReturn($cartActive);
        $affirmConfig->method('getExpressCheckoutMinicartLayout')->willReturn('<div>layout</div>');
        $affirmConfig->method('getExpressCheckoutMinicartStyle')->willReturn($style);
        $affirmConfig->method('getExpressCheckoutCartStyle')->willReturn($cartStyle);
        $affirmConfig->method('getExpressCheckoutCartLayout')->willReturn('<div>cart layout</div>');
        $provider = $this->createMock(ConfigProvider::class);
        if ($providerFailure) {
            $provider->method('getConfig')->willThrowException($providerFailure);
        }
        $providerConfig = ['payment' => [ConfigProvider::CODE => [
            'apiKeyPublic' => 'pk',
            'script' => 'https://cdn1.affirm.com/js/v2/affirm.js',
            'locale' => 'en_US',
            'countryCode' => 'USA',
            'merchant' => ['user_cancel_url' => '/cancel'],
            'expressShippingUrl' => 'https://shop.example.com/affirm/express/shippingtotals'
        ]]];
        if (!$providerFailure) {
            $provider->method('getConfig')->willReturn($providerConfig);
        }
        $store = $this->createMock(StoreInterface::class);
        $store->method('getCode')->willReturn('default');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $plugin = new ConfigPlugin(
            $affirmConfig,
            $provider,
            $storeManager,
            $logger ?: $this->createMock(Logger::class)
        );
        return $plugin->afterGetConfig($this->createMock(Sidebar::class), $result);
    }

    public function testAddsExpressConfigWhenOnlyCartActive()
    {
        $result = $this->applyPlugin(false, [], true);
        $this->assertFalse($result['affirmExpress']['minicartActive']);
        $this->assertTrue($result['affirmExpress']['cartActive']);
        $this->assertSame('<div>cart layout</div>', $result['affirmExpress']['cartLayout']);
    }

    public function testAddsExpressConfigWhenActive()
    {
        $result = $this->applyPlugin(true, ['checkoutUrl' => '/checkout']);
        $this->assertSame('/checkout', $result['checkoutUrl']);
        $this->assertSame('default', $result['affirmExpress']['storeCode']);
        $this->assertSame('pk', $result['affirmExpress']['publicApiKey']);
        $this->assertSame('express', $result['affirmExpress']['merchant']['checkout_variant']);
        $this->assertSame('/cancel', $result['affirmExpress']['merchant']['user_cancel_url']);
        $this->assertSame(
            'https://shop.example.com/affirm/express/shippingtotals',
            $result['affirmExpress']['merchant']['shipping_and_totals_callback_url']
        );
        $this->assertSame('<div>layout</div>', $result['affirmExpress']['layout']);
    }

    public function testLeavesConfigUnchangedWhenInactive()
    {
        $this->assertSame(['checkoutUrl' => '/checkout'], $this->applyPlugin(false, ['checkoutUrl' => '/checkout']));
    }

    public function testLeavesConfigUnchangedAndLogsWhenTheExpressConfigCannotBeBuilt()
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('error')->with(
            $this->stringContains('config could not be built'),
            ['exception' => 'Affirm is unavailable']
        );

        $result = $this->applyPlugin(
            true,
            ['checkoutUrl' => '/checkout'],
            false,
            new \RuntimeException('Affirm is unavailable'),
            $logger
        );

        $this->assertSame(['checkoutUrl' => '/checkout'], $result);
    }

    public function testOnlyTheAsLowAsStyleAsksForThePromoMessage()
    {
        $default = $this->applyPlugin(true, []);
        $asLowAs = $this->applyPlugin(true, [], false, null, null, MinicartLayout::STYLE_AS_LOW_AS);

        $this->assertFalse($default['affirmExpress']['promo']);
        $this->assertTrue($asLowAs['affirmExpress']['promo']);
    }

    public function testTheCartAsLowAsStyleAsksForThePromoMessageWhenTheCartButtonIsOn()
    {
        $on = $this->applyPlugin(false, [], true, null, null, MinicartLayout::STYLE_OR_CONTINUE_WITH, CartLayout::STYLE_AS_LOW_AS);
        $off = $this->applyPlugin(true, [], false, null, null, MinicartLayout::STYLE_OR_CONTINUE_WITH, CartLayout::STYLE_AS_LOW_AS);

        $this->assertTrue($on['affirmExpress']['promo']);
        $this->assertFalse($off['affirmExpress']['promo']);
    }
}

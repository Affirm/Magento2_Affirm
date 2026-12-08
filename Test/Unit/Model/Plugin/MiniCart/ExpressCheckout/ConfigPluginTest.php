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
        string $layout = '<div>layout</div>',
        string $cartLayout = '<div>cart layout</div>'
    ): array {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutMinicartActive')->willReturn($active);
        $affirmConfig->method('isExpressCheckoutCartActive')->willReturn($cartActive);
        $affirmConfig->method('getExpressCheckoutMinicartLayout')->willReturn($layout);
        $affirmConfig->method('getExpressCheckoutCartLayout')->willReturn($cartLayout);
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

    public function testTheDefaultAsLowAsMarkupAsksForThePromoMessage()
    {
        $default = $this->applyPlugin(true, []);
        $asLowAs = $this->applyPlugin(
            true,
            [],
            false,
            null,
            null,
            MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_AS_LOW_AS)
        );

        $this->assertFalse($default['affirmExpress']['promo']);
        $this->assertTrue($asLowAs['affirmExpress']['promo']);
    }

    public function testCustomMarkupWithThePromoMessageAsksForItWhateverTheStyle()
    {
        $custom = $this->applyPlugin(true, [], false, null, null, '<p class="Affirm-As-Low-As"></p>');

        $this->assertTrue($custom['affirmExpress']['promo']);
    }

    public function testCustomMarkupWithoutThePromoMessageDoesNotAskForIt()
    {
        $markup = str_replace(
            'affirm-as-low-as',
            'my-message',
            MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_AS_LOW_AS)
        );
        $custom = $this->applyPlugin(true, [], false, null, null, $markup);

        $this->assertFalse($custom['affirmExpress']['promo']);
    }

    public function testTheCartMarkupAsksForThePromoMessageWhenTheCartButtonIsOn()
    {
        $cartLayout = CartLayout::getDefaultLayout(CartLayout::STYLE_AS_LOW_AS);
        $on = $this->applyPlugin(false, [], true, null, null, '<div>layout</div>', $cartLayout);
        $off = $this->applyPlugin(true, [], false, null, null, '<div>layout</div>', $cartLayout);

        $this->assertTrue($on['affirmExpress']['promo']);
        $this->assertFalse($off['affirmExpress']['promo']);
    }

    public function testTheMinicartMarkupDoesNotAskForThePromoMessageWhenTheMinicartButtonIsOff()
    {
        $layout = MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_AS_LOW_AS);
        $result = $this->applyPlugin(false, [], true, null, null, $layout);

        $this->assertFalse($result['affirmExpress']['promo']);
    }
}

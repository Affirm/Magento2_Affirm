<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Config\Backend\CartLayout;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ButtonConfigTest extends TestCase
{
    private function buttonConfig(
        bool $minicartActive,
        bool $cartActive,
        string $layout = '<div>layout</div>',
        string $cartLayout = '<div>cart layout</div>',
        ?\Throwable $providerFailure = null
    ): ButtonConfig {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutMinicartActive')->willReturn($minicartActive);
        $affirmConfig->method('isExpressCheckoutCartActive')->willReturn($cartActive);
        $affirmConfig->method('getExpressCheckoutMinicartLayout')->willReturn($layout);
        $affirmConfig->method('getExpressCheckoutCartLayout')->willReturn($cartLayout);
        $provider = $this->createMock(ConfigProvider::class);
        if ($providerFailure) {
            $provider->method('getConfig')->willThrowException($providerFailure);
        } else {
            $provider->method('getConfig')->willReturn(['payment' => [ConfigProvider::CODE => [
                'apiKeyPublic' => 'pk',
                'script' => 'https://cdn1.affirm.com/js/v2/affirm.js',
                'locale' => 'en_US',
                'countryCode' => 'USA',
                'merchant' => ['user_cancel_url' => '/cancel'],
                'expressShippingUrl' => 'https://shop.example.com/affirm/express/shippingtotals'
            ]]]);
        }
        $store = $this->createMock(StoreInterface::class);
        $store->method('getCode')->willReturn('default');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new ButtonConfig($affirmConfig, $provider, $storeManager);
    }

    public function testMinicartConfigHasWhatTheButtonNeeds(): void
    {
        $config = $this->buttonConfig(true, false)->getMinicartConfig();

        $this->assertSame('default', $config['storeCode']);
        $this->assertSame('pk', $config['publicApiKey']);
        $this->assertSame('express', $config['merchant']['checkout_variant']);
        $this->assertSame('/cancel', $config['merchant']['user_cancel_url']);
        $this->assertSame(
            'https://shop.example.com/affirm/express/shippingtotals',
            $config['merchant']['shipping_and_totals_callback_url']
        );
        $this->assertTrue($config['minicartActive']);
        $this->assertSame('<div>layout</div>', $config['layout']);
        $this->assertArrayNotHasKey('cartActive', $config);
        $this->assertArrayNotHasKey('cartLayout', $config);
    }

    public function testCartConfigHasWhatTheButtonNeeds(): void
    {
        $config = $this->buttonConfig(false, true)->getCartConfig();

        $this->assertSame('pk', $config['publicApiKey']);
        $this->assertSame('express', $config['merchant']['checkout_variant']);
        $this->assertTrue($config['cartActive']);
        $this->assertSame('<div>cart layout</div>', $config['cartLayout']);
        $this->assertArrayNotHasKey('minicartActive', $config);
        $this->assertArrayNotHasKey('layout', $config);
    }

    public function testEachConfigIsEmptyWhenItsButtonIsOff(): void
    {
        $this->assertSame([], $this->buttonConfig(false, true)->getMinicartConfig());
        $this->assertSame([], $this->buttonConfig(true, false)->getCartConfig());
    }

    public function testTheCartConfigDoesNotNeedTheMinicartToBeOn(): void
    {
        $this->assertNotSame([], $this->buttonConfig(false, true)->getCartConfig());
    }

    public function testTheConfigCannotBeBuiltWhenTheProviderFails(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->buttonConfig(true, true, '<div>layout</div>', '<div>cart layout</div>', new \RuntimeException('down'))
            ->getMinicartConfig();
    }

    public function testTheDefaultAsLowAsMarkupAsksForThePromoMessage(): void
    {
        $default = $this->buttonConfig(true, true)->getMinicartConfig();
        $asLowAs = $this->buttonConfig(
            true,
            true,
            MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_AS_LOW_AS)
        )->getMinicartConfig();

        $this->assertFalse($default['promo']);
        $this->assertTrue($asLowAs['promo']);
    }

    public function testCustomMarkupWithThePromoMessageAsksForItWhateverTheStyle(): void
    {
        $custom = $this->buttonConfig(true, true, '<p class="Affirm-As-Low-As"></p>')->getMinicartConfig();

        $this->assertTrue($custom['promo']);
    }

    public function testCustomMarkupWithoutThePromoMessageDoesNotAskForIt(): void
    {
        $markup = str_replace(
            'affirm-as-low-as',
            'my-message',
            MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_AS_LOW_AS)
        );

        $this->assertFalse($this->buttonConfig(true, true, $markup)->getMinicartConfig()['promo']);
    }

    public function testEachButtonAsksForThePromoMessageByItsOwnMarkup(): void
    {
        $cartLayout = CartLayout::getDefaultLayout(CartLayout::STYLE_AS_LOW_AS);
        $buttonConfig = $this->buttonConfig(true, true, '<div>layout</div>', $cartLayout);

        $this->assertTrue($buttonConfig->getCartConfig()['promo']);
        $this->assertFalse($buttonConfig->getMinicartConfig()['promo']);
    }
}

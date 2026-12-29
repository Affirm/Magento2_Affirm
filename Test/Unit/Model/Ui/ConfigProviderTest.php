<?php
namespace Astound\Affirm\Test\Unit\Model\Ui;

use Astound\Affirm\Model\Config as ConfigAffirm;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\UrlInterface;
use Magento\Payment\Gateway\ConfigInterface;
use PHPUnit\Framework\TestCase;

class ConfigProviderTest extends TestCase
{
    private function build(
        bool $expressActive,
        string $url = '',
        ?\Throwable $activeCheckFailure = null,
        ?Logger $logger = null
    ): array {
        $affirmConfig = $this->createMock(ConfigAffirm::class);
        if ($activeCheckFailure) {
            $affirmConfig->method('isExpressCheckoutActive')->willThrowException($activeCheckFailure);
        } else {
            $affirmConfig->method('isExpressCheckoutActive')->willReturn($expressActive);
        }
        $affirmConfig->method('getExpressShippingUrl')->willReturn($url);
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnArgument(0);

        $provider = new ConfigProvider(
            $this->createMock(ConfigInterface::class),
            $urlBuilder,
            $this->createMock(CheckoutSession::class),
            $this->createMock(ProductMetadataInterface::class),
            $affirmConfig,
            $logger ?: $this->createMock(Logger::class),
            $this->createMock(\Astound\Affirm\Model\Payment\ConfirmUrlSignature::class)
        );
        return $provider->getConfig()['payment'][ConfigProvider::CODE];
    }

    private const STANDARD_KEYS = ['user_confirmation_url', 'user_cancel_url', 'user_confirmation_url_action'];

    public function testExpressEnabledExposesShippingUrl()
    {
        $config = $this->build(true, 'https://shop.example.com/affirm/shipping');
        $this->assertSame('https://shop.example.com/affirm/shipping', $config['expressShippingUrl']);
        $this->assertTrue($config['expressCheckout']);
    }

    public function testStandardMerchantUnchangedWhenExpressEnabled()
    {
        $config = $this->build(true, 'https://shop.example.com/affirm/shipping');
        $this->assertSame(self::STANDARD_KEYS, array_keys($config['merchant']));
    }

    public function testExpressDisabledHasNoShippingUrl()
    {
        $config = $this->build(false);
        $this->assertSame(self::STANDARD_KEYS, array_keys($config['merchant']));
        $this->assertNull($config['expressShippingUrl']);
        $this->assertFalse($config['expressCheckout']);
    }

    public function testExpressIsOffAndLoggedWhenTheActiveCheckThrows()
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('error')->with(
            $this->stringContains('express checkout state'),
            ['exception' => 'config unreadable']
        );

        $config = $this->build(
            true,
            'https://shop.example.com/affirm/shipping',
            new \RuntimeException('config unreadable'),
            $logger
        );

        $this->assertFalse($config['expressCheckout']);
        $this->assertNull($config['expressShippingUrl']);
        $this->assertSame(self::STANDARD_KEYS, array_keys($config['merchant']));
    }
}

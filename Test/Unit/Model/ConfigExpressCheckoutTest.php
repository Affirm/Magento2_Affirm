<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\Resolver;
use Magento\Store\Model\Store;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfigExpressCheckoutTest extends TestCase
{
    private const ENABLE_PATH = 'payment/affirm_gateway/express_checkout/enable_express_checkout';
    private const URL_PATH = 'payment/affirm_gateway/express_checkout/shipping_and_total_callback_url';
    private const MINICART_PATH = 'payment/affirm_gateway/express_checkout/enable_express_checkout_minicart';
    private const LAYOUT_PATH = 'payment/affirm_gateway/express_checkout/minicart_layout';
    private const WEBSITE_ID = 3;

    /**
     * @param array $values config path => value
     */
    private function config(array $values, ?Logger $logger = null): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function ($path, $scope = null, $scopeCode = null) use ($values) {
                $this->assertSame(ScopeInterface::SCOPE_WEBSITE, $scope);
                $this->assertSame(self::WEBSITE_ID, $scopeCode);
                return $values[$path] ?? null;
            }
        );

        $store = $this->createMock(Store::class);
        $store->method('getWebsiteId')->willReturn(self::WEBSITE_ID);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Config(
            $scopeConfig,
            $storeManager,
            $this->createMock(Resolver::class),
            $this->createMock(Currency::class),
            $this->createMock(TaxConfig::class),
            $logger ?? $this->createMock(Logger::class)
        );
    }

    public function testExpressDisabledByDefault(): void
    {
        $this->assertFalse($this->config([])->isExpressCheckoutEnabled());
    }

    public function testExpressEnabledReadsWebsiteScope(): void
    {
        $this->assertTrue($this->config([self::ENABLE_PATH => '1'])->isExpressCheckoutEnabled());
    }

    public function testConfiguredHttpsUrlIsTrimmedAndReturned(): void
    {
        $config = $this->config([self::URL_PATH => '  https://callbacks.example.com/path  ']);

        $this->assertSame('https://callbacks.example.com/path', $config->getExpressShippingUrl());
    }

    public function testHttpsSchemeCheckIsCaseInsensitive(): void
    {
        $config = $this->config([self::URL_PATH => 'HTTPS://callbacks.example.com/path']);

        $this->assertSame('HTTPS://callbacks.example.com/path', $config->getExpressShippingUrl());
    }

    public function testEmptyOrUnsetUrlReturnsEmptyString(): void
    {
        $this->assertSame('', $this->config([self::URL_PATH => '   '])->getExpressShippingUrl());
        $this->assertSame('', $this->config([])->getExpressShippingUrl());
    }

    #[DataProvider('nonHttpsUrls')]
    public function testNonHttpsUrlReturnsEmptyString(string $url): void
    {
        $this->assertSame('', $this->config([self::URL_PATH => $url])->getExpressShippingUrl());
    }

    public static function nonHttpsUrls(): array
    {
        return [
            'http' => ['http://callbacks.example.com/path'],
            'typo' => ['ttps://callbacks.example.com/path'],
            'no scheme' => ['callbacks.example.com/path'],
        ];
    }

    public function testActiveWhenEnabledWithValidUrl(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
        ]);

        $this->assertTrue($config->isExpressCheckoutActive());
    }

    public function testNotActiveWhenDisabled(): void
    {
        $config = $this->config([self::URL_PATH => 'https://callbacks.example.com/path']);

        $this->assertFalse($config->isExpressCheckoutActive());
    }

    public function testNotActiveWhenEnabledButUrlInvalid(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
        ]);

        $this->assertFalse($config->isExpressCheckoutActive());
    }

    public function testInvalidUrlLogsWarningOncePerRequest(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->stringContains('callback URL is empty or not https'),
            $this->callback(fn($ctx) => $ctx['website_id'] === self::WEBSITE_ID
                && $ctx['configured_url'] === 'http://callbacks.example.com/path')
        );
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
        ], $logger);

        $this->assertFalse($config->isExpressCheckoutActive());
        $this->assertFalse($config->isExpressCheckoutActive());
    }

    public function testNoWarningWhenExpressDisabledOrUrlValid(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->never())->method('warning');

        $this->assertFalse($this->config([self::URL_PATH => 'http://x.example.com'], $logger)->isExpressCheckoutActive());
        $this->assertTrue($this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
        ], $logger)->isExpressCheckoutActive());
    }

    #[DataProvider('blankLayouts')]
    public function testBlankMinicartLayoutFallsBackToTheDefault(?string $stored): void
    {
        $config = $this->config([self::LAYOUT_PATH => $stored]);

        $this->assertSame(MinicartLayout::getDefaultLayout(), $config->getExpressCheckoutMinicartLayout());
    }

    public static function blankLayouts(): array
    {
        return [
            'not set' => [null],
            'empty' => [''],
            'spaces' => ['   '],
            'newlines and tabs' => ["\n\t \n"],
        ];
    }

    public function testConfiguredMinicartLayoutIsReturnedTrimmed(): void
    {
        $config = $this->config([self::LAYOUT_PATH => "  <div>mine</div>\n"]);

        $this->assertSame('<div>mine</div>', $config->getExpressCheckoutMinicartLayout());
    }

    public function testMinicartActiveWhenExpressIsActiveAndTheMinicartIsEnabled(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
            self::MINICART_PATH => '1',
        ]);

        $this->assertTrue($config->isExpressCheckoutMinicartActive());
    }

    public function testMinicartNotActiveWhenItsOwnSettingIsOff(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
            self::MINICART_PATH => '0',
        ]);

        $this->assertFalse($config->isExpressCheckoutMinicartActive());
    }

    public function testMinicartNotActiveWhenExpressIsNotActive(): void
    {
        // The minicart setting alone is not enough: without a usable callback URL there is nothing to call
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
            self::MINICART_PATH => '1',
        ]);

        $this->assertFalse($config->isExpressCheckoutMinicartActive());
    }
}

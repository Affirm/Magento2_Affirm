<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Config\Backend\CartLayout;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Astound\Affirm\Model\Config\Backend\PDPLayout;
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
    private const STYLE_PATH = 'payment/affirm_gateway/express_checkout/minicart_style';
    private const CART_PATH = 'payment/affirm_gateway/express_checkout/enable_express_checkout_cart';
    private const CART_LAYOUT_PATH = 'payment/affirm_gateway/express_checkout/cart_layout';
    private const CART_STYLE_PATH = 'payment/affirm_gateway/express_checkout/cart_style';
    private const PDP_LAYOUT_PATH = 'payment/affirm_gateway/express_checkout/pdp_layout';
    private const PDP_STYLE_PATH = 'payment/affirm_gateway/express_checkout/pdp_style';
    private const PDP_PATH = 'payment/affirm_gateway/express_checkout/enable_express_checkout_pdp';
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

    #[DataProvider('minicartStyles')]
    public function testBlankMinicartLayoutFollowsTheSelectedStyle(string $style, string $file): void
    {
        $config = $this->config([self::STYLE_PATH => $style]);

        $this->assertSame(
            rtrim((string)file_get_contents(dirname(__DIR__, 3) . '/etc/express_checkout/' . $file)),
            $config->getExpressCheckoutMinicartLayout()
        );
    }

    public static function minicartStyles(): array
    {
        return [
            'or continue with' => [MinicartLayout::STYLE_OR_CONTINUE_WITH, 'minicart_layout.html'],
            'as low as' => [MinicartLayout::STYLE_AS_LOW_AS, 'minicart_layout_as_low_as.html'],
            'buy now' => [MinicartLayout::STYLE_BUY_NOW, 'minicart_layout_buy_now.html'],
        ];
    }

    public function testEachStyleHasItsOwnMarkup(): void
    {
        $layouts = array_map([MinicartLayout::class, 'getDefaultLayout'], array_keys(MinicartLayout::STYLE_FILES));

        $this->assertCount(3, array_unique($layouts));
    }

    public function testEveryPdpStyleHasADefaultMarkupFileWithContent(): void
    {
        // A missing file makes getDefaultLayout() throw instead of giving an empty layout
        foreach (array_keys(PDPLayout::STYLE_FILES) as $style) {
            $this->assertNotSame('', PDPLayout::getDefaultLayout($style), $style);
        }
        $this->assertNotSame('', PDPLayout::getDefaultLayout());
    }

    #[DataProvider('unknownStyles')]
    public function testUnknownMinicartStyleGivesTheFirstStyle(?string $stored): void
    {
        $config = $this->config([self::STYLE_PATH => $stored]);

        $this->assertSame(MinicartLayout::STYLE_OR_CONTINUE_WITH, $config->getExpressCheckoutMinicartStyle());
        $this->assertSame(MinicartLayout::getDefaultLayout(), $config->getExpressCheckoutMinicartLayout());
    }

    public static function unknownStyles(): array
    {
        return ['not set' => [null], 'empty' => [''], 'removed style' => ['sparkles']];
    }

    #[DataProvider('cartStyles')]
    public function testBlankCartLayoutFollowsTheSelectedStyle(string $style, string $file): void
    {
        $config = $this->config([self::CART_STYLE_PATH => $style]);

        $this->assertSame(
            rtrim((string)file_get_contents(dirname(__DIR__, 3) . '/etc/express_checkout/' . $file)),
            $config->getExpressCheckoutCartLayout()
        );
    }

    public static function cartStyles(): array
    {
        return [
            'as low as' => [CartLayout::STYLE_AS_LOW_AS, 'cart_layout_as_low_as.html'],
            'check out with' => [CartLayout::STYLE_CHECK_OUT_WITH, 'cart_layout.html'],
            'buy now' => [CartLayout::STYLE_BUY_NOW, 'cart_layout_buy_now.html'],
        ];
    }

    public function testEachCartStyleHasItsOwnMarkup(): void
    {
        $layouts = array_map([CartLayout::class, 'getDefaultLayout'], array_keys(CartLayout::STYLE_FILES));

        $this->assertCount(3, array_unique($layouts));
    }

    #[DataProvider('unknownStyles')]
    public function testUnknownCartStyleGivesCheckOutWith(?string $stored): void
    {
        $config = $this->config([self::CART_STYLE_PATH => $stored]);

        $this->assertSame(CartLayout::STYLE_CHECK_OUT_WITH, $config->getExpressCheckoutCartStyle());
        $this->assertSame(CartLayout::getDefaultLayout(), $config->getExpressCheckoutCartLayout());
    }

    #[DataProvider('pdpStyles')]
    public function testBlankPdpLayoutFollowsTheSelectedStyle(string $style, string $file): void
    {
        $config = $this->config([self::PDP_STYLE_PATH => $style]);

        $this->assertSame(
            rtrim((string)file_get_contents(dirname(__DIR__, 3) . '/etc/express_checkout/' . $file)),
            $config->getExpressCheckoutPdpLayout()
        );
    }

    public static function pdpStyles(): array
    {
        return [
            'check out with' => [PDPLayout::STYLE_CHECK_OUT_WITH, 'pdp_layout_check_out_with.html'],
            'buy now' => [PDPLayout::STYLE_BUY_NOW, 'pdp_layout_buy_now.html'],
            'logo only' => [PDPLayout::STYLE_LOGO_ONLY, 'pdp_layout_logo_only.html'],
        ];
    }

    public function testEachPdpStyleHasItsOwnMarkup(): void
    {
        $layouts = array_map([PDPLayout::class, 'getDefaultLayout'], array_keys(PDPLayout::STYLE_FILES));

        $this->assertCount(3, array_unique($layouts));
    }

    #[DataProvider('unknownStyles')]
    public function testUnknownPdpStyleGivesBuyNow(?string $stored): void
    {
        $config = $this->config([self::PDP_STYLE_PATH => $stored]);

        $this->assertSame(PDPLayout::STYLE_BUY_NOW, $config->getExpressCheckoutPdpStyle());
        $this->assertSame(PDPLayout::getDefaultLayout(), $config->getExpressCheckoutPdpLayout());
    }

    public function testConfiguredPdpLayoutWinsOverTheSelectedStyle(): void
    {
        $config = $this->config([
            self::PDP_STYLE_PATH => PDPLayout::STYLE_BUY_NOW,
            self::PDP_LAYOUT_PATH => "  <div>mine</div>\n"
        ]);

        $this->assertSame('<div>mine</div>', $config->getExpressCheckoutPdpLayout());
    }

    public function testConfiguredCartLayoutWinsOverTheSelectedStyle(): void
    {
        $config = $this->config([
            self::CART_STYLE_PATH => CartLayout::STYLE_BUY_NOW,
            self::CART_LAYOUT_PATH => "  <div>mine</div>\n"
        ]);

        $this->assertSame('<div>mine</div>', $config->getExpressCheckoutCartLayout());
    }

    public function testConfiguredMinicartLayoutWinsOverTheSelectedStyle(): void
    {
        $config = $this->config([
            self::LAYOUT_PATH => '<div>mine</div>',
            self::STYLE_PATH => MinicartLayout::STYLE_BUY_NOW,
        ]);

        $this->assertSame('<div>mine</div>', $config->getExpressCheckoutMinicartLayout());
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

    public function testMinicartOffDoesNotWarnAboutAnInvalidCallbackUrl(): void
    {
        // Every page with the minicart asks; with the button off it must not log "enabled but hidden"
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->never())->method('warning');
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
            self::MINICART_PATH => '0',
        ], $logger);

        $this->assertFalse($config->isExpressCheckoutMinicartActive());
    }

    public function testMinicartOnWarnsAboutAnInvalidCallbackUrl(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('warning');
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
            self::MINICART_PATH => '1',
        ], $logger);

        $this->assertFalse($config->isExpressCheckoutMinicartActive());
    }

    public function testCartActiveWhenExpressIsActiveAndTheCartButtonIsEnabled(): void
    {
        // The config() helper fails the test if the flag is read without the website id
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
            self::CART_PATH => '1',
        ]);

        $this->assertTrue($config->isExpressCheckoutCartActive());
    }

    public function testCartNotActiveWhenItsOwnSettingIsOff(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
            self::CART_PATH => '0',
        ]);

        $this->assertFalse($config->isExpressCheckoutCartActive());
    }

    public function testCartNotActiveWhenExpressIsNotActive(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
            self::CART_PATH => '1',
        ]);

        $this->assertFalse($config->isExpressCheckoutCartActive());
    }

    public function testCartOffDoesNotWarnAboutAnInvalidCallbackUrl(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->never())->method('warning');
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'http://callbacks.example.com/path',
            self::CART_PATH => '0',
        ], $logger);

        $this->assertFalse($config->isExpressCheckoutCartActive());
    }

    /**
     * The default the module ships in etc/config.xml for a config path
     */
    private function shippedDefault(string $path): ?string
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/config.xml');
        $node = $xml->xpath('/config/default/' . $path);

        return $node ? (string)$node[0] : null;
    }

    public function testPdpButtonIsOffByDefault(): void
    {
        // The value comes from etc/config.xml, so changing that default to 1 fails this test
        $default = $this->shippedDefault(self::PDP_PATH);
        $this->assertSame('0', $default);

        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
            self::PDP_PATH => $default,
        ]);

        $this->assertFalse($config->isExpressCheckoutPdpActive());
    }

    public function testPdpButtonIsOnWhenItsSettingAndExpressAreOn(): void
    {
        $config = $this->config([
            self::ENABLE_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
            self::PDP_PATH => '1',
        ]);

        $this->assertTrue($config->isExpressCheckoutPdpActive());
    }

    public function testPdpButtonIsOffWhenExpressIsNotEnabled(): void
    {
        $config = $this->config([
            self::PDP_PATH => '1',
            self::URL_PATH => 'https://callbacks.example.com/path',
        ]);

        $this->assertFalse($config->isExpressCheckoutPdpActive());
    }

    public function testPdpButtonIsOffWhenExpressHasNoCallbackUrl(): void
    {
        $config = $this->config([self::PDP_PATH => '1', self::ENABLE_PATH => '1']);

        $this->assertFalse($config->isExpressCheckoutPdpActive());
    }
}

<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\Resolver;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfigUrlOverrideTest extends TestCase
{
    private const API_PATH = 'payment/affirm_gateway/api_url_override';
    private const JS_PATH = 'payment/affirm_gateway/js_url_override';
    private const MODE_PATH = 'payment/affirm_gateway/mode';

    /**
     * @param array $values config path => value
     */
    private function config(array $values): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function ($path) use ($values) {
                return $values[$path] ?? null;
            }
        );

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Config(
            $scopeConfig,
            $storeManager,
            $this->createMock(Resolver::class),
            $this->createMock(Currency::class),
            $this->createMock(TaxConfig::class),
            $this->createMock(Logger::class)
        );
    }

    public static function emptyOverrides(): array
    {
        return ['unset' => [null], 'empty string' => [''], 'whitespace' => ['   ']];
    }

    #[DataProvider('emptyOverrides')]
    public function testDefaultUrlsUsedWhenOverrideEmpty($override): void
    {
        $sandbox = $this->config([self::MODE_PATH => 'sandbox', self::API_PATH => $override, self::JS_PATH => $override]);
        $this->assertSame(Config::API_URL_SANDBOX, $sandbox->getApiUrl());
        $this->assertSame(Config::JS_URL_SANDBOX, $sandbox->getScript());

        $production = $this->config([self::MODE_PATH => 'production', self::API_PATH => $override, self::JS_PATH => $override]);
        $this->assertSame(Config::API_URL_PRODUCTION, $production->getApiUrl());
        $this->assertSame(Config::JS_URL_PRODUCTION, $production->getScript());
    }

    public function testOverridesAreUsedInSandboxModeAndTrimmed(): void
    {
        $config = $this->config([
            self::MODE_PATH => 'sandbox',
            self::API_PATH => '  https://api.thor.example.com  ',
            self::JS_PATH => ' https://cdn.thor.example.com/js/v2/affirm.js ',
        ]);

        $this->assertSame('https://api.thor.example.com', $config->getApiUrl());
        $this->assertSame('https://cdn.thor.example.com/js/v2/affirm.js', $config->getScript());
    }

    public function testOverridesAreIgnoredInProductionMode(): void
    {
        $config = $this->config([
            self::MODE_PATH => 'production',
            self::API_PATH => 'https://api.thor.example.com',
            self::JS_PATH => 'https://cdn.thor.example.com/js/v2/affirm.js',
        ]);

        $this->assertSame(Config::API_URL_PRODUCTION, $config->getApiUrl());
        $this->assertSame(Config::JS_URL_PRODUCTION, $config->getScript());
    }

    public function testApiOverrideHasNoTrailingSlashSoAPathCanBeAppended(): void
    {
        $config = $this->config([self::MODE_PATH => 'sandbox', self::API_PATH => 'https://api.thor.example.com//']);

        $this->assertSame('https://api.thor.example.com', $config->getApiUrl());
    }

    public static function unusableOverrides(): array
    {
        return [
            'http' => ['http://api.thor.example.com'],
            'no scheme' => ['api.thor.example.com'],
            'single label host' => ['https://thor'],
            'junk' => ['not a url'],
        ];
    }

    #[DataProvider('unusableOverrides')]
    public function testAnOverrideThatIsNotAnHttpsUrlIsIgnored(string $override): void
    {
        // A value that bypassed the admin validation must not receive the API keys
        $config = $this->config([self::MODE_PATH => 'sandbox', self::API_PATH => $override, self::JS_PATH => $override]);

        $this->assertSame(Config::API_URL_SANDBOX, $config->getApiUrl());
        $this->assertSame(Config::JS_URL_SANDBOX, $config->getScript());
    }

    public function testApiAndJsOverridesAreIndependent(): void
    {
        $config = $this->config([self::MODE_PATH => 'sandbox', self::API_PATH => 'https://api.thor.example.com']);

        $this->assertSame('https://api.thor.example.com', $config->getApiUrl());
        $this->assertSame(Config::JS_URL_SANDBOX, $config->getScript());
    }

    public function testTheResolversServeTheCallSitesThatDoNotUseConfig(): void
    {
        $this->assertSame(
            'https://api.thor.example.com',
            Config::resolveApiUrl('sandbox', 'https://api.thor.example.com/')
        );
        $this->assertSame(Config::API_URL_PRODUCTION, Config::resolveApiUrl('production', 'https://api.thor.example.com'));
        $this->assertSame(Config::API_URL_SANDBOX, Config::resolveApiUrl('sandbox', null));
        $this->assertSame(Config::JS_URL_SANDBOX, Config::resolveScript('sandbox', false));
    }

    public static function nonProductionModes(): array
    {
        return ['sandbox' => ['sandbox'], 'stage' => ['stage'], 'stage live' => ['stage_live']];
    }

    #[DataProvider('nonProductionModes')]
    public function testOverridesAreUsedInEveryModeButProduction(string $mode): void
    {
        $config = $this->config([
            self::MODE_PATH => $mode,
            self::API_PATH => 'https://api.thor.example.com/',
            self::JS_PATH => 'https://cdn.thor.example.com/js/v2/affirm.js',
        ]);

        $this->assertSame('https://api.thor.example.com', $config->getApiUrl());
        $this->assertSame('https://cdn.thor.example.com/js/v2/affirm.js', $config->getScript());
    }

    public function testStageModesKeepTheirOwnHostsWithoutAnOverride(): void
    {
        $stage = $this->config([self::MODE_PATH => 'stage']);
        $stageLive = $this->config([self::MODE_PATH => 'stage_live']);

        $this->assertSame(Config::API_URL_STAGE, $stage->getApiUrl());
        $this->assertSame(Config::JS_URL_STAGE, $stage->getScript());
        $this->assertSame(Config::API_URL_STAGE_LIVE, $stageLive->getApiUrl());
        $this->assertSame(Config::JS_URL_STAGE_LIVE, $stageLive->getScript());
    }
}

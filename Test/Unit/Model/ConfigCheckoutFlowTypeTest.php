<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\CheckoutFlowType;
use Astound\Affirm\Model\Config;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\Resolver;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfigCheckoutFlowTypeTest extends TestCase
{
    private const FLOW_PATH = 'payment/affirm_gateway/checkout_flow_type';

    private function config($flowType): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function ($path) use ($flowType) {
                return $path === self::FLOW_PATH ? $flowType : null;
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

    public static function flowTypes(): array
    {
        return [
            'redirect as saved by the admin' => ['redirect', CheckoutFlowType::CHECKOUT_FLOW_REDIRECT],
            'modal as saved by the admin' => ['modal', CheckoutFlowType::CHECKOUT_FLOW_MODAL],
            'legacy capitalised default' => ['Modal', CheckoutFlowType::CHECKOUT_FLOW_MODAL],
            'upper case' => ['REDIRECT', CheckoutFlowType::CHECKOUT_FLOW_REDIRECT],
            'surrounding whitespace' => ['  modal ', CheckoutFlowType::CHECKOUT_FLOW_MODAL],
        ];
    }

    #[DataProvider('flowTypes')]
    public function testFlowTypeIsNormalisedToWhatAffirmJsAccepts($stored, string $expected): void
    {
        $this->assertSame($expected, $this->config($stored)->getCheckoutFlowType());
    }

    public function testUnsetFlowTypeIsLeftAlone(): void
    {
        $this->assertNull($this->config(null)->getCheckoutFlowType());
    }

    public static function confirmActions(): array
    {
        return [
            'redirect returns by GET so the session cookie comes along' => ['redirect', 'GET'],
            'redirect saved in capitals' => ['REDIRECT', 'GET'],
            'modal keeps POST' => ['modal', 'POST'],
            'legacy capitalised modal keeps POST' => ['Modal', 'POST'],
            'unset keeps POST' => [null, 'POST'],
        ];
    }

    #[DataProvider('confirmActions')]
    public function testConfirmUrlIsReturnedToByGetOnlyInTheRedirectFlow($stored, string $expected): void
    {
        $this->assertSame($expected, $this->config($stored)->getConfirmUrlAction());
    }
}

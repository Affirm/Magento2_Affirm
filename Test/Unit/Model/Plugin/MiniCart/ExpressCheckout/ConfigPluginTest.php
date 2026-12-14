<?php
namespace Astound\Affirm\Test\Unit\Model\Plugin\MiniCart\ExpressCheckout;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\Model\Plugin\MiniCart\ExpressCheckout\ConfigPlugin;
use Magento\Checkout\Block\Cart\Sidebar;
use PHPUnit\Framework\TestCase;

class ConfigPluginTest extends TestCase
{
    private function applyPlugin(array $result, array $minicartConfig, ?Logger $logger = null, ?\Throwable $failure = null)
    {
        $buttonConfig = $this->createMock(ButtonConfig::class);
        if ($failure) {
            $buttonConfig->method('getMinicartConfig')->willThrowException($failure);
        } else {
            $buttonConfig->method('getMinicartConfig')->willReturn($minicartConfig);
        }
        $plugin = new ConfigPlugin($buttonConfig, $logger ?: $this->createMock(Logger::class));

        return $plugin->afterGetConfig($this->createMock(Sidebar::class), $result);
    }

    public function testAddsTheMinicartConfigWhenTheButtonIsOn()
    {
        $result = $this->applyPlugin(['checkoutUrl' => '/checkout'], ['storeCode' => 'default']);

        $this->assertSame('/checkout', $result['checkoutUrl']);
        $this->assertSame(['storeCode' => 'default'], $result['affirmExpress']);
    }

    public function testLeavesConfigUnchangedWhenTheButtonIsOff()
    {
        $this->assertSame(['checkoutUrl' => '/checkout'], $this->applyPlugin(['checkoutUrl' => '/checkout'], []));
    }

    public function testLeavesConfigUnchangedAndLogsWhenTheExpressConfigCannotBeBuilt()
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('error')->with(
            $this->stringContains('config could not be built'),
            ['exception' => 'Affirm is unavailable']
        );

        $result = $this->applyPlugin(
            ['checkoutUrl' => '/checkout'],
            [],
            $logger,
            new \RuntimeException('Affirm is unavailable')
        );

        $this->assertSame(['checkoutUrl' => '/checkout'], $result);
    }
}

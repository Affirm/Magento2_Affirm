<?php
namespace Astound\Affirm\Test\Unit\Helper;

use Astound\Affirm\Helper\SentryReporter;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\ResourceInterface;
use PHPUnit\Framework\TestCase;

class SentryReporterTest extends TestCase
{
    public function testEachModeReportsItsEnvironment()
    {
        $expected = [
            'sandbox' => 'sandbox',
            'stage' => 'stage',
            'stage_live' => 'stage_live',
            'production' => 'live',
            '' => 'live',
        ];
        foreach ($expected as $mode => $environment) {
            $scopeConfig = $this->createMock(ScopeConfigInterface::class);
            $scopeConfig->method('getValue')->willReturnCallback(
                function ($path) use ($mode) {
                    return $path === SentryReporter::CONFIG_MODE ? $mode : 'https://key@example.test/1';
                }
            );
            $reporter = new SentryReporter($scopeConfig, $this->createMock(ResourceInterface::class));

            $this->assertSame($environment, $reporter->getBrowserConfig()['environment'], 'mode: ' . $mode);
        }
    }
}

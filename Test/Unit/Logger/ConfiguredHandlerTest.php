<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Logger;

use Astound\Affirm\Logger\ConfiguredHandler;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class ConfiguredHandlerTest extends TestCase
{
    private const PATH = 'payment/affirm_gateway/log_level_x';

    private function build(TestHandler $destination, $configured, int $default = Logger::WARNING): Logger
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with(self::PATH)->willReturn($configured);

        return new Logger('test', [new ConfiguredHandler($destination, $scopeConfig, self::PATH, $default)]);
    }

    public function testRecordsAtOrAboveTheConfiguredLevelReachTheDestination(): void
    {
        $destination = new TestHandler();
        $logger = $this->build($destination, '400');

        $logger->warning('below');
        $logger->error('at');
        $logger->critical('above');

        $this->assertCount(2, $destination->getRecords());
    }

    public function testOffSendsNothing(): void
    {
        $destination = new TestHandler();
        $this->build($destination, '0')->critical('x');

        $this->assertCount(0, $destination->getRecords());
    }

    public function testAnEmptyOrInvalidSettingUsesTheDefaultLevel(): void
    {
        foreach ([null, '', 'nope', '-1', ['x']] as $value) {
            $destination = new TestHandler();
            $logger = $this->build($destination, $value, Logger::ERROR);
            $logger->warning('below');
            $logger->error('at');

            $this->assertCount(1, $destination->getRecords(), var_export($value, true));
        }
    }

    public function testEveryDestinationGetsTheRecord(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('100');
        $first = new TestHandler();
        $second = new TestHandler();
        $logger = new Logger('test', [
            new ConfiguredHandler($first, $scopeConfig, self::PATH),
            new ConfiguredHandler($second, $scopeConfig, self::PATH),
        ]);

        $logger->error('x');

        $this->assertCount(1, $first->getRecords());
        $this->assertCount(1, $second->getRecords());
    }

    public function testAFailingDestinationDoesNotBreakTheCallerOrTheOthers(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('100');
        $broken = $this->createMock(\Monolog\Handler\HandlerInterface::class);
        $broken->method('isHandling')->willReturn(true);
        $broken->method('handle')->willThrowException(new \RuntimeException('down'));
        $ok = new TestHandler();
        $logger = new Logger('test', [
            new ConfiguredHandler($broken, $scopeConfig, self::PATH),
            new ConfiguredHandler($ok, $scopeConfig, self::PATH),
        ]);

        $logger->error('x');

        $this->assertCount(1, $ok->getRecords());
    }
}

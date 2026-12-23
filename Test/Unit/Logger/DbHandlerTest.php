<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Logger;

use Astound\Affirm\Logger\ConfiguredHandler;
use Astound\Affirm\Logger\DbHandler;
use Astound\Affirm\Logger\Processor\Redactor;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class DbHandlerTest extends TestCase
{
    private function buildLogger(?array &$captured, bool $insertThrows = false, $configuredLevel = null): Logger
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('insert')->willReturnCallback(
            function ($table, $data) use (&$captured, $insertThrows) {
                if ($insertThrows) {
                    throw new \RuntimeException('db down');
                }
                $captured = ['table' => $table, 'data' => $data];
                return 1;
            }
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with(DbHandler::CONFIG_PATH_LEVEL)->willReturn($configuredLevel);

        // The same wiring as di.xml: the DB destination wrapped in ConfiguredHandler, and the redaction processor
        return new Logger(
            'test',
            [new ConfiguredHandler(
                new DbHandler($resource, $storeManager),
                $scopeConfig,
                DbHandler::CONFIG_PATH_LEVEL,
                Logger::WARNING
            )],
            [new Redactor()]
        );
    }

    public function testErrorIsPersisted(): void
    {
        $captured = null;
        $this->buildLogger($captured)->error('boom', ['uri' => 'api/v2/charges']);

        $this->assertSame('astound_affirm_log', $captured['table']);
        $this->assertSame('ERROR', $captured['data']['level']);
        $this->assertSame('boom', $captured['data']['message']);
        $this->assertSame(2, $captured['data']['store_id']);
        $this->assertSame(['uri' => 'api/v2/charges'], json_decode($captured['data']['context'], true));
    }

    public function testWarningIsPersisted(): void
    {
        $captured = null;
        $this->buildLogger($captured)->warning('refused', ['sku' => 'widget']);

        $this->assertSame('WARNING', $captured['data']['level']);
        $this->assertSame('refused', $captured['data']['message']);
    }

    public function testALowerConfiguredLevelStoresMore(): void
    {
        $captured = null;
        $this->buildLogger($captured, false, '100')->debug('everything');

        $this->assertSame('DEBUG', $captured['data']['level']);
    }

    public function testAHigherConfiguredLevelStoresLess(): void
    {
        $captured = null;
        $logger = $this->buildLogger($captured, false, '400');
        $logger->warning('refused');
        $this->assertNull($captured);

        $logger->error('boom');
        $this->assertSame('ERROR', $captured['data']['level']);
    }

    public function testOffStoresNothing(): void
    {
        $captured = null;
        $logger = $this->buildLogger($captured, false, '0');
        $logger->critical('even this');

        $this->assertNull($captured);
    }

    public function testASettingThatIsNotALevelFallsBackToWarning(): void
    {
        foreach ([null, '', 'warning', '-1', ['x']] as $value) {
            $captured = null;
            $logger = $this->buildLogger($captured, false, $value);
            $logger->info('noise');
            $this->assertNull($captured, var_export($value, true));

            $logger->warning('kept');
            $this->assertSame('WARNING', $captured['data']['level'], var_export($value, true));
        }
    }

    public function testDebugAndInfoAreNotPersisted(): void
    {
        $captured = null;
        $logger = $this->buildLogger($captured);
        $logger->debug('noise');
        $logger->info('still noise');

        $this->assertNull($captured);
    }

    public function testSensitiveContextIsRedacted(): void
    {
        $captured = null;
        $this->buildLogger($captured)->error('boom', [
            'headers' => ['Authorization' => 'Basic abc'],
            'private_api_key' => 'sk_live',
            'ok' => 'visible',
        ]);

        $context = json_decode($captured['data']['context'], true);
        $this->assertSame('[redacted]', $context['headers']['Authorization']);
        $this->assertSame('[redacted]', $context['private_api_key']);
        $this->assertSame('visible', $context['ok']);
    }

    public function testExceptionInContextIsStringified(): void
    {
        $captured = null;
        $this->buildLogger($captured)->error('boom', ['exception' => new \RuntimeException('bad')]);

        $context = json_decode($captured['data']['context'], true);
        $this->assertSame('RuntimeException: bad', $context['exception']);
    }

    public function testDatabaseFailureNeverPropagates(): void
    {
        $captured = null;
        $this->buildLogger($captured, true)->error('boom');

        $this->assertNull($captured);
    }
}

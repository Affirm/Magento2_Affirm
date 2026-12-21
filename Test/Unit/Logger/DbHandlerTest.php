<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Logger;

use Astound\Affirm\Logger\DbHandler;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class DbHandlerTest extends TestCase
{
    private function buildLogger(?array &$captured, bool $insertThrows = false): Logger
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

        return new Logger('test', [new DbHandler($resource, $storeManager)]);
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

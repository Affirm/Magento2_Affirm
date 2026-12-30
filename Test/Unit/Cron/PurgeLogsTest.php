<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Cron;

use Astound\Affirm\Cron\PurgeLogs;
use Astound\Affirm\Model\ResourceModel\Log;
use PHPUnit\Framework\TestCase;

class PurgeLogsTest extends TestCase
{
    public function testPurgesWithRetentionWindow(): void
    {
        $resource = $this->createMock(Log::class);
        $resource->expects($this->once())->method('purgeOlderThan')->with(30)->willReturn(0);

        (new PurgeLogs($resource))->execute();
    }
}

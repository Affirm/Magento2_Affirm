<?php
declare(strict_types=1);

namespace Astound\Affirm\Cron;

use Astound\Affirm\Model\ResourceModel\Log;

/**
 * Removes Affirm error log rows past the retention period.
 */
class PurgeLogs
{
    public const RETENTION_DAYS = 30;

    /**
     * @var Log
     */
    private $logResource;

    /**
     * @param Log $logResource
     */
    public function __construct(Log $logResource)
    {
        $this->logResource = $logResource;
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        $this->logResource->purgeOlderThan(self::RETENTION_DAYS);
    }
}

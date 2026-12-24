<?php
declare(strict_types=1);

namespace Astound\Affirm\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Affirm error log resource model
 */
class Log extends AbstractDb
{
    public const TABLE = 'astound_affirm_log';

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(self::TABLE, 'log_id');
    }

    /**
     * Delete every entry.
     *
     * @return int Number of deleted rows
     */
    public function deleteAll(): int
    {
        return (int)$this->getConnection()->delete($this->getMainTable());
    }

    /**
     * Delete all entries older than the given number of days.
     *
     * @param int $days
     * @return int Number of deleted rows
     */
    public function purgeOlderThan(int $days): int
    {
        $connection = $this->getConnection();
        $threshold = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('-' . max(1, $days) . ' days')
            ->format('Y-m-d H:i:s');

        return (int)$connection->delete(
            $this->getMainTable(),
            ['created_at < ?' => $threshold]
        );
    }
}

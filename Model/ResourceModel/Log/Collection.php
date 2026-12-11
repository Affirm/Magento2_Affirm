<?php
declare(strict_types=1);

namespace Astound\Affirm\Model\ResourceModel\Log;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * Affirm error log collection
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'log_id';

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(
            \Astound\Affirm\Model\Log::class,
            \Astound\Affirm\Model\ResourceModel\Log::class
        );
    }
}

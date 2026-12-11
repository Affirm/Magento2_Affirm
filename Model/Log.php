<?php
declare(strict_types=1);

namespace Astound\Affirm\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * Affirm error log entry
 */
class Log extends AbstractModel
{
    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(\Astound\Affirm\Model\ResourceModel\Log::class);
    }
}

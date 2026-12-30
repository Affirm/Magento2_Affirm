<?php
declare(strict_types=1);

namespace Astound\Affirm\Model\Adminhtml\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Levels for the Affirm logging settings; the values are Monolog level numbers
 */
class LogLevel implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray()
    {
        return [
            ['value' => 100, 'label' => __('Debug')],
            ['value' => 200, 'label' => __('Info')],
            ['value' => 300, 'label' => __('Warning')],
            ['value' => 400, 'label' => __('Error')],
            ['value' => 500, 'label' => __('Critical')],
            ['value' => 0, 'label' => __('Off')],
        ];
    }
}

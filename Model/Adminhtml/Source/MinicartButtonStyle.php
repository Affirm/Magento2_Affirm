<?php
namespace Astound\Affirm\Model\Adminhtml\Source;

use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Looks of the Affirm Express Checkout button in the mini shopping cart
 */
class MinicartButtonStyle implements OptionSourceInterface
{
    /**
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => MinicartLayout::STYLE_OR_CONTINUE_WITH, 'label' => __('Or continue with Affirm')],
            ['value' => MinicartLayout::STYLE_AS_LOW_AS, 'label' => __('Affirm with "As low as" message')],
            ['value' => MinicartLayout::STYLE_BUY_NOW, 'label' => __('Buy now with Affirm')],
        ];
    }
}

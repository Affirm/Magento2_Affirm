<?php
namespace Astound\Affirm\Model\Adminhtml\Source;

use Astound\Affirm\Model\Config\Backend\CartLayout;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Looks of the Affirm Express Checkout button on the shopping cart page
 */
class CartButtonStyle implements OptionSourceInterface
{
    /**
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => CartLayout::STYLE_AS_LOW_AS, 'label' => __('Affirm with "As low as" message')],
            ['value' => CartLayout::STYLE_CHECK_OUT_WITH, 'label' => __('Check out with Affirm')],
            ['value' => CartLayout::STYLE_BUY_NOW, 'label' => __('Buy now with Affirm')],
        ];
    }
}

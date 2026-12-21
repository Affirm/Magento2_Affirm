<?php
namespace Astound\Affirm\Model\Adminhtml\Source;

use Astound\Affirm\Model\Config\Backend\PDPLayout;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Looks of the Affirm Express Checkout button on the product page
 */
class PdpButtonStyle implements OptionSourceInterface
{
    /**
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => PDPLayout::STYLE_BUY_NOW, 'label' => __('Default (Buy now with Affirm)')],
            ['value' => PDPLayout::STYLE_CHECK_OUT_WITH, 'label' => __('Check out with Affirm')],
            ['value' => PDPLayout::STYLE_LOGO_ONLY, 'label' => __('Affirm logo only')],
        ];
    }
}

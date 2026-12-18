<?php
namespace Astound\Affirm\Model\Adminhtml\Source;

use Astound\Affirm\Model\Config\Backend\PdpLayout;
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
            ['value' => PdpLayout::STYLE_BUY_NOW, 'label' => __('Default (Buy now with Affirm)')],
            ['value' => PdpLayout::STYLE_CHECK_OUT_WITH, 'label' => __('Check out with Affirm')],
            ['value' => PdpLayout::STYLE_LOGO_ONLY, 'label' => __('Affirm logo only')],
        ];
    }
}

<?php
namespace Astound\Affirm\Block\System\Config\Form\Field;

use Astound\Affirm\Model\Adminhtml\Source\MinicartButtonStyle as StyleSource;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Magento\Backend\Block\Template\Context;

/**
 * Radio selector of the mini shopping cart Express Checkout button style, with a small preview of each style
 */
class MinicartButtonStyle extends AbstractButtonStyle
{
    const PREVIEWS = [
        MinicartLayout::STYLE_OR_CONTINUE_WITH => 'Astound_Affirm::images/minicart-style-or-continue-with.svg',
        MinicartLayout::STYLE_AS_LOW_AS => 'Astound_Affirm::images/minicart-style-as-low-as.svg',
        MinicartLayout::STYLE_BUY_NOW => 'Astound_Affirm::images/minicart-style-buy-now.svg',
    ];

    const LAYOUT_CLASS = MinicartLayout::class;

    /**
     * @param Context $context
     * @param StyleSource $styles
     * @param array $data
     */
    public function __construct(Context $context, StyleSource $styles, array $data = [])
    {
        parent::__construct($context, $styles, $data);
    }
}

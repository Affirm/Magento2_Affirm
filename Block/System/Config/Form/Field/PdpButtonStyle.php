<?php
namespace Astound\Affirm\Block\System\Config\Form\Field;

use Astound\Affirm\Model\Adminhtml\Source\PdpButtonStyle as StyleSource;
use Astound\Affirm\Model\Config\Backend\PDPLayout;
use Magento\Backend\Block\Template\Context;

/**
 * Radio selector of the product page Express Checkout button style, with a small preview of each style
 */
class PdpButtonStyle extends AbstractButtonStyle
{
    const PREVIEWS = [
        PDPLayout::STYLE_CHECK_OUT_WITH => 'Astound_Affirm::images/pdp-style-check-out-with.svg',
        PDPLayout::STYLE_LOGO_ONLY => 'Astound_Affirm::images/pdp-style-logo-only.svg',
        PDPLayout::STYLE_BUY_NOW => 'Astound_Affirm::images/pdp-style-buy-now.svg',
    ];

    const LAYOUT_CLASS = PDPLayout::class;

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

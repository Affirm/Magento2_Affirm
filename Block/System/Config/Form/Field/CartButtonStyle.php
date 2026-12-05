<?php
namespace Astound\Affirm\Block\System\Config\Form\Field;

use Astound\Affirm\Model\Adminhtml\Source\CartButtonStyle as StyleSource;
use Astound\Affirm\Model\Config\Backend\CartLayout;
use Magento\Backend\Block\Template\Context;

/**
 * Radio selector of the shopping cart Express Checkout button style, with a small preview of each style
 */
class CartButtonStyle extends AbstractButtonStyle
{
    const PREVIEWS = [
        CartLayout::STYLE_AS_LOW_AS => 'Astound_Affirm::images/cart-style-as-low-as.svg',
        CartLayout::STYLE_CHECK_OUT_WITH => 'Astound_Affirm::images/cart-style-check-out-with.svg',
        CartLayout::STYLE_BUY_NOW => 'Astound_Affirm::images/cart-style-buy-now.svg',
    ];

    const LAYOUT_CLASS = CartLayout::class;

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

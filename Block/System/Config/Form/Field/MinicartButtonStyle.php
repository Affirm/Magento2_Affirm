<?php
namespace Astound\Affirm\Block\System\Config\Form\Field;

use Astound\Affirm\Model\Adminhtml\Source\MinicartButtonStyle as StyleSource;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Radio selector of the mini shopping cart Express Checkout button style, with a small preview of each style
 */
class MinicartButtonStyle extends Field
{
    /**
     * Preview image of each style
     */
    const PREVIEWS = [
        MinicartLayout::STYLE_OR_CONTINUE_WITH => 'Astound_Affirm::images/minicart-style-or-continue-with.svg',
        MinicartLayout::STYLE_AS_LOW_AS => 'Astound_Affirm::images/minicart-style-as-low-as.svg',
        MinicartLayout::STYLE_BUY_NOW => 'Astound_Affirm::images/minicart-style-buy-now.svg',
    ];

    /**
     * @var StyleSource
     */
    private $styles;

    /**
     * @param Context $context
     * @param StyleSource $styles
     * @param array $data
     */
    public function __construct(Context $context, StyleSource $styles, array $data = [])
    {
        $this->styles = $styles;
        parent::__construct($context, $data);
    }

    /**
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $options = $this->styles->toOptionArray();
        $selected = (string)$element->getValue();
        if (!isset(self::PREVIEWS[$selected])) {
            $selected = (string)$options[0]['value'];
        }
        $disabled = $element->getDisabled() ? ' disabled="disabled"' : '';

        $html = '<style>'
            . '.affirm-style-option{align-items:center;display:flex;gap:16px;margin:0 0 12px}'
            . '.affirm-style-option label{align-items:center;cursor:pointer;display:flex;gap:16px}'
            . '.affirm-style-option img{border-radius:3px;display:block;height:64px;width:200px}'
            . '.affirm-style-option input:checked ~ img{box-shadow:0 0 0 2px #1a1160}'
            . '</style><div class="affirm-style-options">';

        foreach ($options as $option) {
            $value = (string)$option['value'];
            $id = $element->getHtmlId() . '_' . $value;
            $html .= '<div class="affirm-style-option"><label for="' . $this->escapeHtmlAttr($id) . '">'
                . '<input type="radio" id="' . $this->escapeHtmlAttr($id) . '"'
                . ' name="' . $this->escapeHtmlAttr($element->getName()) . '"'
                . ' value="' . $this->escapeHtmlAttr($value) . '"'
                . ($value === $selected ? ' checked="checked"' : '') . $disabled . '/>'
                . '<span>' . $this->escapeHtml($option['label']) . '</span>'
                . '<img src="' . $this->escapeUrl($this->getViewFileUrl(self::PREVIEWS[$value])) . '" alt=""/>'
                . '</label></div>';
        }

        return $html . '</div>';
    }
}

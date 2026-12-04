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
            . '.affirm-style-table{border-collapse:collapse}'
            . '.affirm-style-table th{padding:0 16px 8px 0;text-align:left}'
            . '.affirm-style-table td{border-top:1px solid #e3e3e3;padding:10px 16px 10px 0;vertical-align:middle}'
            . '.affirm-style-table td.affirm-style-select{text-align:center;width:40px}'
            . '.affirm-style-table label{cursor:pointer}'
            . '.affirm-style-table img{border-radius:3px;display:block;height:64px;width:200px}'
            . '</style><table class="affirm-style-table"><thead><tr><th></th><th>'
            . $this->escapeHtml((string)__('Style')) . '</th><th>' . $this->escapeHtml((string)__('Preview'))
            . '</th></tr></thead><tbody>';

        foreach ($options as $option) {
            $value = (string)$option['value'];
            $id = $this->escapeHtmlAttr($element->getHtmlId() . '_' . $value);
            $preview = $this->escapeUrl($this->getViewFileUrl(self::PREVIEWS[$value]));
            $html .= '<tr><td class="affirm-style-select"><input type="radio" id="' . $id . '"'
                . ' name="' . $this->escapeHtmlAttr($element->getName()) . '"'
                . ' value="' . $this->escapeHtmlAttr($value) . '"'
                . ($value === $selected ? ' checked="checked"' : '') . $disabled . '/></td>'
                . '<td><label for="' . $id . '">' . $this->escapeHtml((string)$option['label']) . '</label></td>'
                . '<td><label for="' . $id . '"><img src="' . $preview . '" alt=""/></label></td></tr>';
        }

        return $html . '</tbody></table>' . $this->getSyncScript($element, $options);
    }

    /**
     * Fill the layout field with the markup of a style as soon as it is selected
     *
     * @param AbstractElement $element
     * @param array $options
     * @return string
     */
    private function getSyncScript(AbstractElement $element, array $options)
    {
        $layouts = [];
        foreach ($options as $option) {
            $layouts[(string)$option['value']] = MinicartLayout::getDefaultLayout($option['value']);
        }
        $layoutId = preg_replace('/minicart_style$/', 'minicart_layout', $element->getHtmlId());

        return '<script>(function () {'
            . 'var layouts = ' . json_encode($layouts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
            . 'document.querySelectorAll(\'input[name="' . $this->escapeJs($element->getName()) . '"]\')'
            . '.forEach(function (radio) {'
            . 'radio.addEventListener("change", function () {'
            . 'var layout = document.getElementById(' . json_encode($layoutId) . ');'
            . 'if (radio.checked && layout && layouts[radio.value] !== undefined) { layout.value = layouts[radio.value]; }'
            . '});});'
            . '})();</script>';
    }
}

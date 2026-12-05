<?php
namespace Astound\Affirm\Block\System\Config\Form\Field;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Radio selector of an Express Checkout button style, with a small preview of each style; the minicart and cart
 * pickers set their own styles, previews and default markup
 */
abstract class AbstractButtonStyle extends Field
{
    /**
     * Preview image of each style, by style value
     */
    const PREVIEWS = [];

    /**
     * Class with the default markup of each style (getDefaultLayout($style))
     */
    const LAYOUT_CLASS = '';

    /**
     * @var OptionSourceInterface
     */
    private $styles;

    /**
     * @param Context $context
     * @param OptionSourceInterface $styles
     * @param array $data
     */
    public function __construct(Context $context, OptionSourceInterface $styles, array $data = [])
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
        if (!isset(static::PREVIEWS[$selected])) {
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
            $preview = $this->escapeUrl($this->getViewFileUrl(static::PREVIEWS[$value]));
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
        $layoutClass = static::LAYOUT_CLASS;
        $layouts = [];
        foreach ($options as $option) {
            $layouts[(string)$option['value']] = $layoutClass::getDefaultLayout($option['value']);
        }
        $layoutId = preg_replace('/_style$/', '_layout', $element->getHtmlId());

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

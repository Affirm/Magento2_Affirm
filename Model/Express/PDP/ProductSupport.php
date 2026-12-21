<?php
namespace Astound\Affirm\Model\Express\PDP;

use Magento\Catalog\Model\Product;

/**
 * Which products the Express Checkout button on the product page can buy. A product outside this list gets no
 * button, and the server rejects it if the request is made anyway.
 */
class ProductSupport
{
    /** Types whose options the cart item carries: configurable_item_options, bundle_options and custom_options */
    const TYPES = ['simple', 'configurable', 'bundle'];

    /**
     * Custom option types the item cannot carry: a file is uploaded with the add to cart form, and a date or time
     * is several fields that the cart item's custom_options (one value per option) cannot hold
     */
    const UNSUPPORTED_OPTION_TYPES = ['file', 'date', 'date_time', 'time'];

    /**
     * @param Product $product
     * @return bool
     */
    public function isSupported($product)
    {
        if (!in_array($product->getTypeId(), self::TYPES, true)) {
            return false;
        }
        if ($product->isDisabled() || !$product->isVisibleInSiteVisibility() || !$product->isSalable()) {
            return false;
        }
        foreach ((array)$product->getOptions() as $option) {
            if (in_array($option->getType(), self::UNSUPPORTED_OPTION_TYPES, true)) {
                return false;
            }
        }
        return true;
    }
}

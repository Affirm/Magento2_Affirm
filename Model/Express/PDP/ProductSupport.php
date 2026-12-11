<?php
namespace Astound\Affirm\Model\Express\PDP;

use Magento\Catalog\Model\Product;

/**
 * Which products the Express Checkout button on the product page can buy. A product outside this list gets no
 * button, and the server rejects it if the request is made anyway.
 */
class ProductSupport
{
    /** Types whose options the product form posts in a shape Quote::addProduct() takes as it is */
    const TYPES = ['simple', 'configurable', 'bundle'];

    /** Option type of a file upload; the file is posted with the add to cart form and cannot be sent here */
    const FILE_OPTION_TYPE = 'file';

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
            if ($option->getType() === self::FILE_OPTION_TYPE) {
                return false;
            }
        }
        return true;
    }
}

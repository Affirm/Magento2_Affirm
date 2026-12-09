<?php
namespace Astound\Affirm\Api;

/**
 * Starts an Express Checkout from the product page, for the product being viewed only
 *
 * @api
 */
interface ExpressProductCheckoutInterface
{
    /**
     * Put the product with the shopper's chosen quantity and options in a quote of its own (the shopper's cart is
     * left as it is) and return the checkout object for Affirm, as AffirmCheckoutManagerInterface::initCheckout()
     * does, plus the confirmation and cancel URLs of this purchase in merchant_urls.
     *
     * @param int $productId
     * @param string $formData The product form as the page serialized it (name=value pairs joined by &)
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function initProductCheckout($productId, $formData);
}

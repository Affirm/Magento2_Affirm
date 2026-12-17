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
     * The item is the one the cart API takes: the product's sku, the quantity and, for the options, product_option
     * with configurable_item_options, bundle_options or custom_options.
     *
     * @param \Magento\Quote\Api\Data\CartItemInterface $cartItem
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Magento\Framework\Exception\NoSuchEntityException When the product page button is disabled (404)
     */
    public function initProductCheckout(\Magento\Quote\Api\Data\CartItemInterface $cartItem);
}

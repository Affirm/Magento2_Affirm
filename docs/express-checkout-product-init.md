# Express Checkout: product page init endpoint

Starts an Affirm Express Checkout for the one product being viewed on a product page, without touching the shopper's
cart. The product page button (`js/view/express-button.js`) calls it, then opens Affirm with the object it returns.

| | |
|---|---|
| URL | `https://<store>/rest/<store_code>/V1/affirm/checkout/express/PDPCheckoutInit` (`/rest/V1/...` for the default store view) |
| Method | `POST` |
| Auth | Anonymous (`etc/webapi.xml`, resource `anonymous`) |
| Interface | `Astound\Affirm\Api\ExpressProductCheckoutInterface::initProductCheckout()` |
| Implemented by | `Model\Express\PDP\ProductDetailPageCheckoutManager` |
| Called by | The shopper's browser (the product page) |

Unlike the Shipping & Totals callback (see [express-checkout-shipping-totals.md](express-checkout-shipping-totals.md)),
this is a normal Magento REST route, so it is in `/swagger` and errors use Magento's REST error body.

## When it is available

It answers `404` unless Express Checkout is on **and** the product page button is on (**Stores > Configuration > Sales >
Payment Methods > Affirm > Affirm Express Checkout Settings**: `enable_express_checkout` and
`enable_express_checkout_pdp`; the second is off by default).

## Request

Headers:

* `Content-Type: application/json`
* `Cookie: form_key=<form key>`: the form key cookie of the page
* `X-Form-Key: <form key>`: the same value, which the page's JavaScript reads from the cookie. A header, not a query
  parameter, so it stays out of access and proxy logs
* `Origin` (or `Referer`): a browser sends one of them with a POST. When present it must be on the store's own host.
  A call with neither is allowed.

Body: a `cartItem`, the item the cart API takes. Only the product's `sku`, the `qty` and the options are read; nothing
else the page holds is trusted.

```json
{
  "cartItem": {
    "sku": "shirt",
    "qty": 2,
    "product_option": {
      "extension_attributes": {
        "configurable_item_options": [{"option_id": 93, "option_value": 52}]
      }
    }
  }
}
```

`product_option.extension_attributes` takes one of:

| Product | Key | Item |
|---|---|---|
| Configurable | `configurable_item_options` | `{"option_id": <attribute id>, "option_value": <option value id>}` |
| Bundle | `bundle_options` | `{"option_id": <bundle option id>, "option_qty": <qty>, "option_selections": [<selection id>, ...]}` |
| Any (custom options) | `custom_options` | `{"option_id": <custom option id>, "option_value": "<value>"}`; a list of values for a checkbox or multiple select is joined with `,` |

Supported products: simple, configurable and bundle, with custom options except file upload, date, date and time,
and time. The product must be enabled, visible, salable and in the store's website. A `qty` of 0 or less is refused.

## Success response (`200`)

The route returns the checkout as a **JSON string**, which Magento's REST layer wraps once more: the body is a JSON
string whose content is the JSON document below. Amounts are integers in cents.

```json
{
  "order_increment_id": "000000061",
  "product_types": ["simple"],
  "currency": "USD",
  "address": {
    "shipping": {"name": {"full_name": " ", "first": null, "last": null}, "address": {"line": [""], "city": null, "state": null, "postcode": null, "country": null}},
    "billing": {"name": {"full_name": " ", "first": null, "last": null}, "address": {"line": [""], "city": null, "state": null, "postcode": null, "country": null}}
  },
  "metadata": {
    "platform_type": "Magento 2",
    "platform_version": "2.4.9 Community",
    "platform_affirm": "4.0.11",
    "mode": "modal",
    "subtotal": 2500
  },
  "express_checkout": true,
  "items": [
    {
      "display_name": "Widget",
      "sku": "widget",
      "unit_price": 2500,
      "qty": 1,
      "item_image_url": "https://shop.example.com/media/catalog/product/w/i/widget.jpg",
      "item_url": "https://shop.example.com/widget.html"
    }
  ],
  "merchant_urls": {
    "user_confirmation_url": "https://shop.example.com/affirm/payment/confirm?express_cart_id=0a1b2c3d4e5f60718293a4b5c6d7e8f9",
    "user_cancel_url": "https://shop.example.com/widget.html"
  }
}
```

It is the object `AffirmCheckoutManager::initCheckout()` builds for the cart, plus `merchant_urls`.
`financing_program`, `discounts` and, on Adobe Commerce, `wrapped_items` appear when they apply. The addresses are
empty: Affirm collects them. `order_increment_id` is the quote's reserved order id, which Affirm sends back to the
[Shipping & Totals](express-checkout-shipping-totals.md) callback.

* `user_confirmation_url` carries `express_cart_id`, the masked id of the quote made for this purchase. When Affirm
  redirects the shopper there, `Controller\Payment\Confirm` loads that quote (not the shopper's cart) and places the
  order from it, also when the cross-site request arrives without the shopper's session.
* `user_cancel_url` is the product page.

## Errors

Magento's REST error body: `{"message": "<text>"}`. The refusals are also logged (warnings) through the module
logger, which the Affirm error log viewer shows.

| HTTP | Message | Cause |
|---|---|---|
| `404` | `Affirm Express Checkout is not available.` | Express Checkout or the product page button is off |
| `400` | `Invalid request. Please refresh the page and try again.` | `Origin`/`Referer` names another site |
| `400` | `Invalid form key. Please refresh the page and try again.` | `X-Form-Key` header missing, empty or different from the cookie |
| `400` | `This product is not available.` | Unknown sku |
| `400` | `This product cannot be bought with Affirm Express Checkout.` | Disabled, hidden or other-website product, an unsupported type or an unsupported custom option |
| `400` | `Please enter a valid quantity.` | `qty` of 0 or less |
| `400` | `The product <sku> could not be added to the Affirm Express Checkout: <reason>` | Core refused the add: out of stock, quantity limits, a required option missing. `<reason>` is core's text |
| `400` | `Affirm Express Checkout is not available.` | The checkout came back without the express object (also logged as an error) |

## How the quote is made

* A guest cart of its own (`GuestCartManagementInterface::createEmptyCart()`), never put in the shopper's session, so
  the shopper's cart is left as it is. The shopper's customer group is set on it so prices match the page.
* **Reuse:** the session remembers the quote it made, with a signature of the product, quantity, options, customer
  group and store view. The same choice reuses it, so repeated clicks do not leave a quote each. A different size,
  colour or quantity, a login or a store view switch gets a new quote.
* Quotes that are never confirmed are removed by Magento's `sales_clean_quotes` cron (after 30 days by default,
  `checkout/cart/delete_quote_after`).

## Security notes

The route is anonymous and saves a quote. The form key and `Origin` checks keep other **websites** from driving a
visitor's browser. They do **not** stop a script, which can send any value; the guard against abuse by a script is
that the route can only create quotes for catalog products and nothing in them is trusted beyond sku, quantity and
options.

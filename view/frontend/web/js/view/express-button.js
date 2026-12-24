/**
 * Affirm Express Checkout button shown in the minicart, on the cart page under "Go to Checkout" and on the
 * product page. Runs outside the checkout page, so it does not use the checkout quote model or
 * window.checkoutConfig; config comes from the page itself (cart and product page buttons) or
 * window.checkout.affirmExpress (minicart).
 */
define([
    'Astound_Affirm/js/model/error-reporter',
    'uiComponent',
    'jquery',
    'mage/url',
    'mage/storage',
    'mage/translate',
    'Magento_Customer/js/customer-data',
    'Astound_Affirm/js/model/affirm-sdk',
    'Astound_Affirm/js/model/express-cart-item',
    // Adds $.fn.valid(), which checks the product form on the product page
    'jquery/validate',
    // Adds $.mage.cookies, which has the form key the product page call sends; no argument, so it goes last
    'mage/cookies'
], function (errorReporter, Component, $, url, storage, $t, customerData, affirmSdk, expressCartItem) {
    'use strict';

    // Prefix of what the button writes to the browser console, so it can be told from the page's other messages
    var LOG_PREFIX = 'Affirm Express:';

    // The promo refresh is page-wide, so the minicart and cart buttons together subscribe to cart changes once
    var promoSubscribed = false;

    // Set in sessionStorage as the shopper is sent to Affirm, so only a page restored after that is reloaded
    var REDIRECT_FLAG = 'affirmExpressRedirected';

    // The page-wide pageshow listener is added once, however many buttons the page has
    var pageshowEventListenerAdded = false;

    return Component.extend({
        defaults: {
            template: 'Astound_Affirm/minicart/express-button',
            // 'minicart', 'cart' or 'pdp': which "Enable button ..." setting controls this instance
            location: 'minicart',
            // The button's config. The cart and product pages give it here; the minicart's comes from
            // window.checkout.affirmExpress
            expressConfig: null
        },

        /**
         * Read on each use rather than when the module loads, so the order the minicart config is set in cannot
         * leave it undefined.
         *
         * @return {Object|undefined}
         */
        getExpressConfig: function () {
            return this.expressConfig || (window.checkout || {}).affirmExpress;
        },

        /**
         * The "As low as" style shows Affirm's promo message, which the SDK fills in: load it on the page and
         * fill the message again whenever the cart changes.
         *
         * @return {Object}
         */
        initialize: function () {
            var expressConfig;

            this._super();
            expressConfig = this.getExpressConfig();
            if (expressConfig && expressConfig.promo) {
                this.loadSdk(expressConfig);
                if (!promoSubscribed) {
                    promoSubscribed = true;
                    customerData.get('cart').subscribe(this.refreshPromo.bind(this));
                }
                this.refreshPromo();
            }

            return this;
        },

        /**
         * Affirm opens as a full page redirect, so the browser's Back button can bring the page back from its
         * back/forward cache exactly as it was left: the loading mask on, the Affirm SDK holding the finished
         * checkout, and the button doing nothing when pressed again. A page restored after the shopper was sent to
         * Affirm is reloaded so the button starts clean; any other restored page is left as it is.
         *
         * Called as the shopper is sent to Affirm, so a page that cannot do that never listens.
         */
        bindPageRestore: function () {
            try {
                window.sessionStorage.setItem(REDIRECT_FLAG, '1');
            } catch (e) {
                // Storage can be blocked; the page is then left as the browser restored it
                return;
            }
            if (pageshowEventListenerAdded) {
                return;
            }
            pageshowEventListenerAdded = true;
            window.addEventListener('pageshow', function (event) {
                var sentToAffirm = false;

                if (!event.persisted) {
                    return;
                }
                try {
                    sentToAffirm = window.sessionStorage.getItem(REDIRECT_FLAG) === '1';
                    window.sessionStorage.removeItem(REDIRECT_FLAG);
                } catch (e) {
                    return;
                }
                if (sentToAffirm) {
                    window.location.reload();
                }
            });
        },

        /**
         * @param {Object} expressConfig window.checkout.affirmExpress
         */
        loadSdk: function (expressConfig) {
            affirmSdk.load({
                public_api_key: expressConfig.publicApiKey,
                script: expressConfig.script,
                locale: expressConfig.locale,
                country_code: expressConfig.countryCode
            });
        },

        /**
         * Fill in the "As low as" message once the SDK is ready; waits a tick so the new amount is in the markup.
         */
        refreshPromo: function () {
            window.setTimeout(function () {
                if (window.affirm && window.affirm.ui && window.affirm.ui.ready) {
                    window.affirm.ui.ready(function () {
                        window.affirm.ui.refresh();
                    });
                }
            }, 0);
        },

        /**
         * Cart subtotal in cents, for the "As low as" message
         *
         * @return {Number}
         */
        getAsLowAsAmount: function () {
            var cart = customerData.get('cart')();

            return Math.round((Number(cart.subtotalAmount) || 0) * 100);
        },

        /**
         * Markup configured in Stores > Configuration > Sales > Payment Methods > Affirm
         * ("Mini Shopping Cart layout", "Shopping Cart layout" or "Product Page layout", by location).
         * Rendered with Knockout bindings applied, so it can use isVisible() and startExpressCheckout().
         *
         * Empty when Express or the button is off: the component is registered on every page and
         * window.checkout.affirmExpress is not set then.
         *
         * @return {String}
         */
        getLayout: function () {
            var expressConfig = this.getExpressConfig();

            if (!expressConfig) {
                return '';
            }

            if (this.location === 'pdp') {
                return expressConfig.pdpLayout;
            }

            return this.location === 'cart' ? expressConfig.cartLayout : expressConfig.layout;
        },

        /**
         * Only shown when Express Checkout is active and, except on the product page, the cart has items.
         *
         * @return {Boolean}
         */
        isVisible: function () {
            var cart;
            var expressConfig = this.getExpressConfig();

            if (this.location === 'pdp') {
                return !!expressConfig && !!expressConfig.pdpActive;
            }
            cart = customerData.get('cart')();

            return !!expressConfig && !!expressConfig[this.location + 'Active'] && !!cart.summary_count && !!cart.possible_onepage_checkout;
        },

        /**
         * The product form: the one the button is printed in, then Magento's own by id. A bundle's button is
         * printed outside the form, which the id finds.
         *
         * @return {jQuery} Empty when the page has no product form
         */
        getProductForm: function () {
            var form = $('#affirm-express-pdp').closest('form');

            return form.length ? form : $('#product_addtocart_form');
        },

        /**
         * The item the cart API takes (sku, qty and product_option) for what the shopper chose in the product form,
         * worked out by the express-cart-item model.
         *
         * @param {jQuery} form
         * @param {String} sku
         * @return {Object}
         */
        getCartItem: function (form, sku) {
            return expressCartItem(form.serializeArray(), sku);
        },

        /**
         * The server call that starts the checkout. On the product page it sends the item the shopper chose in the
         * product form (quantity and options) and the server buys only that product; elsewhere it starts from the
         * shopper's cart.
         *
         * @return {jqXHR|null} null when the product form is missing or not valid; Magento shows the messages of an
         *     invalid form
         */
        initCheckout: function () {
            var expressConfig = this.getExpressConfig();
            var form;

            if (this.location !== 'pdp') {
                return storage.post(
                    url.build('rest/' + expressConfig.storeCode + '/V1/affirm/order/init'),
                    JSON.stringify({express: true})
                );
            }
            form = this.getProductForm();
            if (!form.length) {
                // Without it the server would buy one of the product with none of the chosen options
                console.error(LOG_PREFIX, 'the product form was not found, so the checkout was not started');
                this.showError();

                return null;
            }
            if (!form.valid()) {
                console.warn(LOG_PREFIX, 'the product form is not valid, so the checkout was not started');

                return null;
            }

            return storage.post(
                url.build('rest/' + expressConfig.storeCode + '/V1/affirm/checkout/express/PDPCheckoutInit'),
                JSON.stringify({cartItem: this.getCartItem(form, expressConfig.sku)}),
                true,
                'application/json',
                // The form key ties the call to the shopper's session; the server refuses the route without it. It
                // goes in a header rather than the URL, which would put it in access and proxy logs.
                {'X-Form-Key': $.mage.cookies.get('form_key') || ''}
            );
        },

        /**
         * Init checkout on the server with express=true, then open Affirm.
         */
        startExpressCheckout: function () {
            var self = this;
            var request;

            $('body').trigger('processStart');
            try {
                request = this.initCheckout();
            } catch (e) {
                errorReporter.captureException('express_prepare', e);
                // Reading the form can fail before any request is sent, and nothing else would stop the spinner
                console.error(LOG_PREFIX, 'the checkout could not be prepared', e);
                this.showError();
                $('body').trigger('processStop');

                return;
            }
            if (!request) {
                $('body').trigger('processStop');

                return;
            }
            request.done(function (response) {
                var result;

                try {
                    result = typeof response === 'string' ? JSON.parse(response) : response;
                    self.openAffirm(result);
                } catch (e) {
                    errorReporter.captureException('express_open', e);
                    console.error(LOG_PREFIX, 'the response cannot be used to open Affirm', e, response);
                    self.showError();
                }
            }).fail(function (jqXHR) {
                errorReporter.captureRequestFailure('express_init', jqXHR);
                console.error(
                    LOG_PREFIX,
                    'the request to start the checkout failed',
                    jqXHR.status,
                    jqXHR.responseJSON ? jqXHR.responseJSON.message : jqXHR.statusText
                );
                self.showError();
            }).always(function () {
                $('body').trigger('processStop');
            });
        },

        /**
         * Build the express checkout object. shipping and total are intentionally omitted. The items come from
         * the server: the minicart section only holds the first few lines of the cart.
         *
         * @param {Object} result initCheckout response
         */
        openAffirm: function (result) {
            var expressConfig = this.getExpressConfig();
            var checkout;

            if (!result.express_checkout || !result.order_increment_id || !result.items) {
                throw new Error('Express checkout is not available');
            }
            this.loadSdk(expressConfig);
            checkout = {
                // The product page buy has its own confirmation and cancel URLs, which identify its quote
                merchant: $.extend({}, expressConfig.merchant, result.merchant_urls || {}),
                config: {financial_product_key: null},
                // Enterprise returns gift wrapping and printed cards separately; the standard checkout adds them too
                items: result.items.concat(result.wrapped_items || []),
                order_id: result.order_increment_id,
                discounts: result.discounts,
                metadata: result.metadata,
                currency: result.currency,
                locale: expressConfig.locale,
                country_code: expressConfig.countryCode
            };
            if (result.financing_program) {
                checkout.financing_program = result.financing_program;
            }
            this.bindPageRestore();
            window.affirm.checkout(checkout);
            window.affirm.checkout.post();
        },

        showError: function () {
            customerData.set('messages', {
                messages: [{
                    type: 'error',
                    text: $t('We could not start Affirm Express Checkout. Please try again.')
                }]
            });
        }
    });
});

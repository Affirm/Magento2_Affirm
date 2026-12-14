/**
 * Affirm Express Checkout button shown in the minicart and on the cart page under "Go to Checkout".
 * Runs outside the checkout page, so it does not use the checkout quote model or
 * window.checkoutConfig; config comes from the cart page (cart button) or window.checkout.affirmExpress (minicart).
 */
define([
    'uiComponent',
    'jquery',
    'mage/url',
    'mage/storage',
    'mage/translate',
    'Magento_Customer/js/customer-data',
    'Astound_Affirm/js/model/affirm-sdk'
], function (Component, $, url, storage, $t, customerData, affirmSdk) {
    'use strict';

    // The promo refresh is page-wide, so the minicart and cart buttons together subscribe to cart changes once
    var promoSubscribed = false;

    return Component.extend({
        defaults: {
            template: 'Astound_Affirm/minicart/express-button',
            // 'minicart' or 'cart': which "Enable button in ..." setting controls this instance
            location: 'minicart',
            // The button's config. The cart page gives it here; the minicart's comes from window.checkout.affirmExpress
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
         * ("Mini Shopping Cart layout" or "Shopping Cart layout", by location).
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

            return this.location === 'cart' ? expressConfig.cartLayout : expressConfig.layout;
        },

        /**
         * Only shown when Express Checkout is active and the cart has items.
         *
         * @return {Boolean}
         */
        isVisible: function () {
            var cart = customerData.get('cart')();
            var expressConfig = this.getExpressConfig();

            return !!expressConfig && !!expressConfig[this.location + 'Active'] && !!cart.summary_count && !!cart.possible_onepage_checkout;
        },

        /**
         * Init checkout on the server with express=true, then open Affirm.
         */
        startExpressCheckout: function () {
            var self = this;
            var expressConfig = this.getExpressConfig();

            $('body').trigger('processStart');
            storage.post(
                url.build('rest/' + expressConfig.storeCode + '/V1/affirm/order/init'),
                JSON.stringify({express: true})
            ).done(function (response) {
                var result;

                try {
                    result = typeof response === 'string' ? JSON.parse(response) : response;
                    self.openAffirm(result);
                } catch (e) {
                    self.showError();
                }
            }).fail(function () {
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
                merchant: expressConfig.merchant,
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

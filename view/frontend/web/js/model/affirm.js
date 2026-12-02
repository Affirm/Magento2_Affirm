/*
 *
 *  * BSD 3-Clause License
 *  *
 *  * Copyright (c) 2018, Affirm
 *  * All rights reserved.
 *  *
 *  * Redistribution and use in source and binary forms, with or without
 *  * modification, are permitted provided that the following conditions are met:
 *  *
 *  *  Redistributions of source code must retain the above copyright notice, this
 *  *   list of conditions and the following disclaimer.
 *  *
 *  *  Redistributions in binary form must reproduce the above copyright notice,
 *  *   this list of conditions and the following disclaimer in the documentation
 *  *   and/or other materials provided with the distribution.
 *  *
 *  *  Neither the name of the copyright holder nor the names of its
 *  *   contributors may be used to endorse or promote products derived from
 *  *   this software without specific prior written permission.
 *  *
 *  * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 *  * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 *  * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 *  * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 *  * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 *  * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 *  * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 *  * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 *  * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 *  * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 *
 */
/*jshint browser:true jquery:true*/
/*global alert*/
define([
    "underscore",
    "Magento_Checkout/js/model/quote",
    "mage/url",
    'Magento_Customer/js/model/customer'
], function (_, quote, url, customer) {
    'use strict';
    var configData = window.checkoutConfig.payment['affirm_gateway'];
    // checkout_variant value Affirm expects for Express Checkout
    var EXPRESS_CHECKOUT_VARIANT = 'express';
    return {
        items: [],
        shipping: null,
        billing: null,
        config: configData.config,
        merchant: configData.merchant,
        discounts: null,
        orderId: null,
        shippingAmount: null,
        tax_amount: null,
        total: null,
        currency: configData.currency,
        locale: configData.locale,
        country_code: configData.CountryCode,

        /**
         * Get checkout data
         *
         * @returns {{merchant: (*|affirm2_ee_new.pub.static.frontend.Magento.blank.en_US.Astound_Affirm.js.model.affirm.merchant|affirm2_ee_new.pub.static.frontend.Magento.blank.en_US.Astound_Affirm.js.model.affirm.getData.merchant|affirm2_ee_new.pub.static.frontend.Magento.luma.en_US.Astound_Affirm.js.model.affirm.merchant|affirm2_ee_new.pub.static.frontend.Magento.luma.en_US.Astound_Affirm.js.model.affirm.getData.merchant|checkout.merchant), config: (*|affirm2_ee_new.pub.static.frontend.Magento.luma.en_US.Magento_Shipping.js.view.checkout.shipping.shipping-policy.config|affirm2_ee_new.vendor.magento.module-shipping.view.frontend.web.js.view.checkout.shipping.shipping-policy.config|affirm2_ee_new.pub.static.frontend.Magento.blank.en_US.Magento_Shipping.js.view.checkout.shipping.shipping-policy.config|exports.file.options.config|exports.test.options.config), items: *, order_id: *, shipping_amount: (null|affirm2_ee_new.pub.static.frontend.Magento.luma.en_US.Astound_Affirm.js.model.affirm.shippingAmount|affirm2_ee_new.pub.static.frontend.Magento.blank.en_US.Astound_Affirm.js.model.affirm.shippingAmount|number)}}
         */
        getData: function() {
            var _self = this;
            this.prepareItems();
            this.prepareTotals();
            this.initMetadata();
            var data = _self.getBaseData();
            if (_self.expressCheckout) {
                // Express Checkout sends no shipping address, shipping amount, tax or total: Affirm collects the
                // address and computes the amounts through the callback, and the cart may not have a shipping
                // address (prepareAddress cannot handle that).
                data.merchant = _self.getExpressMerchantVariant();
            } else {
                data.merchant = _self.merchant;
                data.shipping_amount = _self.shippingAmount;
                data.tax_amount = _self.tax_amount;
                data.total = _self.total;
                data.shipping = _self.prepareAddress('shipping');
            }
            return data;
        },

        /**
         * Checkout data that does not depend on the shipping address or method
         *
         * @returns {Object}
         */
        getBaseData: function() {
            var _self = this;
            return {
                config: _self.config,
                items: _self.items,
                order_id: _self.order_id,
                billing: _self.prepareAddress('billing'),
                discounts: _self.discounts,
                metadata: _self.metadata,
                currency: _self.currency,
                locale: _self.locale,
                country_code: _self.country_code
            };
        },

        /**
         * Prepare items data
         */
        prepareItems: function() {
            var quoteItems = quote.getItems();
            for (var i=0; i < quoteItems.length; i++) {
                this.items.push({
                    display_name : quoteItems[i].name,
                    sku : quoteItems[i].sku,
                    unit_price : parseInt(quoteItems[i].price * 100),
                    qty : quoteItems[i].qty,
                    item_image_url : quoteItems[i].thumbnail,
                    item_url : (quoteItems[i].product.request_path) ?
                        url.build(quoteItems[i].product.request_path) : quoteItems[i].thumbnail
                });
            }
        },

        /**
         * Init metadata
         */
        initMetadata: function() {
            if (!this.metadata.shipping_type && quote.shippingMethod()) {
                this.metadata.shipping_type =
                    quote.shippingMethod().carrier_title + ' - ' + quote.shippingMethod().method_title;
            }
        },

        /**
         * Set order id
         *
         * @param orderId
         */
        setOrderId: function(orderId) {
            if (orderId) {
                this.orderId = orderId;
            }
        },

        /**
         * Prepare totals data
         */
        prepareTotals: function() {
            var totals = quote.getTotals()();
            this.shippingAmount = this.convertPriceToCents(totals.base_shipping_amount);
            this.total = this.convertPriceToCents(totals.base_grand_total);
            this.tax_amount = this.convertPriceToCents(totals.base_tax_amount);
        },

        /**
         * Convert price to cents
         *
         * @param price
         * @returns {*}
         */
        convertPriceToCents: function(price) {
            if (price && price > 0) {
                price = Math.round(price*100);
                return price;
            }
            return 0;
        },

        /**
         * Prepare address data
         *
         * @param type
         * @returns {{}}
         */
        prepareAddress: function(type) {
            var name, address, fullname, firstName, lastName, street, result = {};
            if (type == 'shipping') {
                address = quote.shippingAddress();
            } else if (type == 'billing') {
                address = quote.billingAddress();
            }
            if (address.lastname ? address.lastname : this.address[type].name.last) {
                firstName = address.firstname ? address.firstname : this.address[type].name.first;
                lastName = address.lastname ? address.lastname : this.address[type].name.last;
                fullname = firstName + ' ' + lastName;
            } else {
                fullname = address.firstname ? address.firstname : this.address[type].name.first;
            }
            name = {
                "full": fullname
            };
            if (address.street !== undefined) {
                street = address.street[0];
            } else {
                street = this.address[type].address.line[0];
            }
            result["address"] = {
                "street1": street,
                "city": address.city ? address.city : this.address[type].address.city,
                "region1_code": address.regionCode ? address.regionCode : this.address[type].address.state,
                "postal_code": address.postcode ? address.postcode : this.address[type].address.postcode,
                "country": address.countryId ? address.countryId : this.address[type].address.country
             };
            result["name"] = name;
            if (address.street !== undefined) {
                if (address.street[1]) {
                    result.address.street2 = address.street[1];
                }
            } else if(this.address[type].address.line[1]) {
                result.address.street2 = this.address[type].address.line[1]
            }
            if (address.telephone) {
                result.phone_number = address.telephone;
            }
            if (!customer.isLoggedIn()) {
                result.email = quote.guestEmail;
            } else if (customer.customerData.email) {
                result.email = customer.customerData.email;
            }
            return result;
        },

        /**
         * Standard merchant block plus the Express-only fields
         *
         * @returns {Object}
         */
        getExpressMerchantVariant: function() {
            return _.extend({}, this.merchant, {
                checkout_variant: EXPRESS_CHECKOUT_VARIANT,
                shipping_and_totals_callback_url: configData.expressShippingUrl
            });
        },

        /**
         * Specify order Data
         *
         * Called from action/send-to-affirm-checkout.js with the parsed JSON
         * returned by AffirmCheckoutManager::initCheckout(), right before the
         * Affirm checkout object is built and opened.
         *
         * @param data
         * @param {boolean} express True only when started from the Express Checkout button
         */
        prepareOrderData: function(data, express) {
            if (data.order_increment_id !== 'undefined') {
                this.order_id = data.order_increment_id;
            }
            // Per-call: express only when the Express button asked for it and the
            // server confirmed it is active. Standard checkout is never affected.
            this.expressCheckout = !!(express && configData.expressCheckout && data.express_checkout);
            if (express && !this.expressCheckout) {
                // Falls back to the standard checkout; make a dropped flag (e.g. request body stripped
                // by a proxy) or an inactive Express config visible instead of failing silently
                window.console.warn(
                    'Affirm Express Checkout was requested but not confirmed by the server; using standard checkout.'
                );
            }
            if (data.discounts) {
                this.setDiscounts(data.discounts);
            }
            if (data.metadata) {
                this.setMetadata(data.metadata);
            }
            if (data.financing_program) {
                this.setFinancingProgram(data.financing_program);
            }

            if (data.product_types) {
                this.setProductTypes(data.product_types);
            }

            if (data.address) {
                this.setAddress(data.address);
            }
        },

        /**
         * Add items
         *
         * @param items
         */
        addItems: function (items) {
            if (items !== 'undefined') {
                this.items = _.union(this.items, items);
            }
        },

        /**
         * Specify discount
         *
         * @param discounts
         */
        setDiscounts: function(discounts) {
            if (discounts) {
                this.discounts = discounts;
            }
        },

        /**
         * Specify metadata
         *
         * @param metadata
         */
        setMetadata: function(metadata) {
            if (metadata) {
                this.metadata = metadata;
            }
        },

        /**
         * Specify financing program
         *
         * @param financing_program
         */
        setFinancingProgram: function(financing_program) {
            if (financing_program) {
                this.financing_program = financing_program;
            }
        },

        /**
         * list of productTypes
         *
         * @param product Type Array
         */
        setProductTypes: function(product_types) {
            if (product_types) {
                this.product_types = product_types;
            }
        },

        /**
         * Specify address
         *
         * @param quote address
         */
        setAddress: function(address) {
            if (address) {
                this.address = address;
            }
        },

        /**
         * Get specified financing program
         *
         * @return string
         */
        getFinancingProgram: function() {
            return this.financing_program;
        }
    }
});

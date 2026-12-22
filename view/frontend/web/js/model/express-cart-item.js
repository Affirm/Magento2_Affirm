/**
 * Turns what the shopper chose in the product form into the item the cart API takes (sku, qty and
 * product_option). Kept apart from the button so it can be tested without a page.
 *
 * The field names are those of Magento's own templates:
 * - super_attribute[<attributeId>]: a configurable option
 * - bundle_option[<optionId>]: a bundle's radio or select; bundle_option[<optionId>][]: a multiple select;
 *   bundle_option[<optionId>][<selectionId>]: a checkbox; the value of each is the selection id
 * - bundle_option_qty[<optionId>]: the quantity of a bundle option
 * - options[<optionId>] and options[<optionId>][]: a custom option (a list of values for a checkbox or a
 *   multiple select)
 */
define([], function () {
    'use strict';

    var CONFIGURABLE = /^super_attribute\[(\d+)\]$/;
    var BUNDLE_SELECTION = /^bundle_option\[(\d+)\](?:\[(\d*)\])?$/;
    var BUNDLE_QTY = /^bundle_option_qty\[(\d+)\]$/;
    var CUSTOM = /^options\[(\d+)\](\[\])?$/;

    /**
     * @param {Object} bundle Options by id, each {selections: [], qty}
     * @param {String} optionId
     * @return {Object}
     */
    function bundleOption(bundle, optionId) {
        bundle[optionId] = bundle[optionId] || {selections: [], qty: 1};

        return bundle[optionId];
    }

    /**
     * @param {Array} fields What jQuery's serializeArray() gives: [{name, value}]
     * @param {String} sku
     * @return {Object}
     */
    return function (fields, sku) {
        var item = {sku: sku, qty: 1};
        var configurable = [];
        var bundle = {};
        var custom = {};
        var extension = {};

        fields.forEach(function (field) {
            var name = field.name;
            var value = field.value;
            var match;

            if (name === 'qty') {
                item.qty = parseFloat(value) || 0;
            } else if ((match = name.match(CONFIGURABLE)) && value !== '') {
                configurable.push({option_id: parseInt(match[1], 10), option_value: parseInt(value, 10)});
            } else if ((match = name.match(BUNDLE_SELECTION)) && value !== '') {
                // A checkbox carries the selection id in the name as well as in the value
                bundleOption(bundle, match[1]).selections.push(parseInt(match[2] || value, 10));
            } else if ((match = name.match(BUNDLE_QTY))) {
                bundleOption(bundle, match[1]).qty = parseFloat(value) || 1;
            } else if ((match = name.match(CUSTOM)) && value !== '') {
                custom[match[1]] = custom[match[1]] !== undefined ? custom[match[1]] + ',' + value : value;
            }
        });

        if (configurable.length) {
            extension.configurable_item_options = configurable;
        }
        extension.bundle_options = Object.keys(bundle).filter(function (optionId) {
            return bundle[optionId].selections.length;
        }).map(function (optionId) {
            return {
                option_id: parseInt(optionId, 10),
                option_qty: bundle[optionId].qty,
                option_selections: bundle[optionId].selections
            };
        });
        extension.custom_options = Object.keys(custom).map(function (optionId) {
            return {option_id: parseInt(optionId, 10), option_value: custom[optionId]};
        });
        ['bundle_options', 'custom_options'].forEach(function (key) {
            if (!extension[key].length) {
                delete extension[key];
            }
        });
        if (Object.keys(extension).length) {
            item.product_option = {extension_attributes: extension};
        }

        return item;
    };
});

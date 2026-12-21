/**
 * Jasmine spec of the product form parser, in the format of Magento's JS unit tests
 * (dev/tests/js/jasmine). Not run by CI.
 */
define(['Astound_Affirm/js/model/express-cart-item'], function (expressCartItem) {
    'use strict';

    function fields(map) {
        return map.map(function (pair) {
            return {name: pair[0], value: pair[1]};
        });
    }

    describe('Astound_Affirm/js/model/express-cart-item', function () {
        it('takes a plain product as its sku and quantity', function () {
            expect(expressCartItem(fields([['qty', '3'], ['form_key', 'abc']]), 'widget'))
                .toEqual({sku: 'widget', qty: 3});
        });

        it('has a quantity of 0 when the field is not a number, so the server refuses it', function () {
            expect(expressCartItem(fields([['qty', 'x']]), 'widget').qty).toBe(0);
        });

        it('collects the chosen configurable options and skips an unchosen one', function () {
            expect(expressCartItem(fields([
                ['qty', '2'], ['super_attribute[93]', '52'], ['super_attribute[141]', '168'],
                ['super_attribute[7]', '']
            ]), 'shirt')).toEqual({
                sku: 'shirt',
                qty: 2,
                product_option: {extension_attributes: {configurable_item_options: [
                    {option_id: 93, option_value: 52},
                    {option_id: 141, option_value: 168}
                ]}}
            });
        });

        it('reads a bundle radio or select, whose value is the selection id', function () {
            expect(expressCartItem(fields([['bundle_option[1]', '11'], ['bundle_option_qty[1]', '2']]), 'kit')
                .product_option.extension_attributes.bundle_options)
                .toEqual([{option_id: 1, option_qty: 2, option_selections: [11]}]);
        });

        it('reads a bundle multiple select, one field per chosen selection', function () {
            expect(expressCartItem(fields([['bundle_option[2][]', '21'], ['bundle_option[2][]', '22']]), 'kit')
                .product_option.extension_attributes.bundle_options)
                .toEqual([{option_id: 2, option_qty: 1, option_selections: [21, 22]}]);
        });

        it('reads bundle checkboxes, named by option and selection id', function () {
            expect(expressCartItem(fields([['bundle_option[3][31]', '31'], ['bundle_option[3][33]', '33']]), 'kit')
                .product_option.extension_attributes.bundle_options)
                .toEqual([{option_id: 3, option_qty: 1, option_selections: [31, 33]}]);
        });

        it('takes the selection from the name of a checkbox when its value differs', function () {
            expect(expressCartItem(fields([['bundle_option[3][31]', 'on']]), 'kit')
                .product_option.extension_attributes.bundle_options)
                .toEqual([{option_id: 3, option_qty: 1, option_selections: [31]}]);
        });

        it('leaves out a bundle option that has a quantity but no selection', function () {
            expect(expressCartItem(fields([['bundle_option[1]', ''], ['bundle_option_qty[1]', '2']]), 'kit'))
                .toEqual({sku: 'kit', qty: 1});
        });

        it('collects custom options, joining the values of a checkbox or multiple select', function () {
            expect(expressCartItem(fields([
                ['options[5]', 'A.B.'], ['options[6][]', 'x'], ['options[6][]', 'y'], ['options[8]', '']
            ]), 'mug').product_option.extension_attributes.custom_options).toEqual([
                {option_id: 5, option_value: 'A.B.'},
                {option_id: 6, option_value: 'x,y'}
            ]);
        });

        it('gives no product_option when nothing was chosen', function () {
            expect(expressCartItem(fields([['qty', '1']]), 'widget').product_option).toBeUndefined();
        });
    });
});

<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\ShippingCalculation;
use PHPUnit\Framework\TestCase;

class ShippingCalculationTest extends TestCase
{
    private const OPTIONS = [[
        'shipping_type' => 'flatrate_flatrate',
        'shipping_label' => 'Flat Rate - Fixed',
        'shipping_amount' => 500,
        'tax_amount' => 164,
        'total' => 2864,
    ]];

    public function testCalculatedCarriesTheOptionsAndNoError()
    {
        $calculation = ShippingCalculation::calculated(self::OPTIONS, 2200);

        $this->assertFalse($calculation->hasErrors());
        $this->assertSame(self::OPTIONS, $calculation->getOptions());
        $this->assertSame(2200, $calculation->getSubtotal());
        $this->assertNull($calculation->getError());
    }

    public function testFailedCarriesTheErrorAndNoOptions()
    {
        $calculation = ShippingCalculation::failed(
            Errors::INVENTORY_UNAVAILABLE,
            'One or more items are unavailable'
        );

        $this->assertTrue($calculation->hasErrors());
        $this->assertSame([], $calculation->getOptions());
        $this->assertSame(0, $calculation->getSubtotal());
        $this->assertSame(
            ['error_code' => Errors::INVENTORY_UNAVAILABLE, 'message' => 'One or more items are unavailable'],
            $calculation->getError()
        );
    }

    public function testFailedWithFieldsIncludesThem()
    {
        $calculation = ShippingCalculation::failed(
            Errors::UNSUPPORTED_SHIPPING_ZONE,
            'Shipping to this country is not supported',
            ['shipping.country']
        );

        $this->assertSame(['shipping.country'], $calculation->getError()['fields']);
    }
}

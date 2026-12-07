<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\CountryResolution;
use Astound\Affirm\Model\Express\Errors;
use PHPUnit\Framework\TestCase;

class CountryResolutionTest extends TestCase
{
    public function testFoundCarriesTheCountryIdAndNoError()
    {
        $resolution = CountryResolution::found('US');

        $this->assertFalse($resolution->hasErrors());
        $this->assertSame('US', $resolution->getCountryId());
        $this->assertNull($resolution->getError());
    }

    public function testFailedCarriesTheErrorAndNoCountryId()
    {
        $resolution = CountryResolution::failed(
            Errors::UNSUPPORTED_SHIPPING_ZONE,
            'Shipping to this country is not supported',
            ['shipping.country']
        );

        $this->assertTrue($resolution->hasErrors());
        $this->assertNull($resolution->getCountryId());
        $this->assertSame(
            [
                'error_code' => Errors::UNSUPPORTED_SHIPPING_ZONE,
                'message' => 'Shipping to this country is not supported',
                'fields' => ['shipping.country'],
            ],
            $resolution->getError()
        );
    }

    public function testFailedWithoutFieldsOmitsTheFieldsKey()
    {
        $resolution = CountryResolution::failed(Errors::INVALID_SHIPPING_ADDRESS, 'Unknown country');

        $this->assertSame(
            ['error_code' => Errors::INVALID_SHIPPING_ADDRESS, 'message' => 'Unknown country'],
            $resolution->getError()
        );
    }
}

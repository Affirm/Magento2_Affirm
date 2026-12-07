<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\RegionResolution;
use PHPUnit\Framework\TestCase;

class RegionResolutionTest extends TestCase
{
    public function testFoundCarriesTheRegionAndNoError()
    {
        $resolution = RegionResolution::found(12, 'California');

        $this->assertFalse($resolution->hasErrors());
        $this->assertSame(12, $resolution->getRegionId());
        $this->assertSame('California', $resolution->getRegionName());
        $this->assertNull($resolution->getError());
    }

    public function testFoundWithoutARegionIdKeepsTheStateText()
    {
        $resolution = RegionResolution::found(null, 'Somewhere');

        $this->assertFalse($resolution->hasErrors());
        $this->assertNull($resolution->getRegionId());
        $this->assertSame('Somewhere', $resolution->getRegionName());
    }

    public function testFailedCarriesTheErrorAndNoRegion()
    {
        $resolution = RegionResolution::failed(
            Errors::INVALID_SHIPPING_ADDRESS,
            'Unknown state for this country',
            ['shipping.state']
        );

        $this->assertTrue($resolution->hasErrors());
        $this->assertNull($resolution->getRegionId());
        $this->assertNull($resolution->getRegionName());
        $this->assertSame(
            [
                'error_code' => Errors::INVALID_SHIPPING_ADDRESS,
                'message' => 'Unknown state for this country',
                'fields' => ['shipping.state'],
            ],
            $resolution->getError()
        );
    }
}

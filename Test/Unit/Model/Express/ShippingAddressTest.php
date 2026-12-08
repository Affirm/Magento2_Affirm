<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\ShippingAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShippingAddressTest extends TestCase
{
    private function address(array $override = []): array
    {
        return $override + [
            'line1' => '650 California St',
            'line2' => 'Floor 12',
            'city' => 'San Francisco',
            'state' => 'CA',
            'zipcode' => '94108',
            'country' => 'USA',
        ];
    }

    public function testFieldsAreKeptAsSent()
    {
        $address = ShippingAddress::fromArray($this->address(['city' => ' San Francisco ', 'zipcode' => '0']));

        $this->assertSame('650 California St', $address->getLine1());
        $this->assertSame('Floor 12', $address->getLine2());
        $this->assertSame(' San Francisco ', $address->getCity());
        $this->assertSame('CA', $address->getState());
        $this->assertSame('0', $address->getZipcode());
        $this->assertSame('USA', $address->getCountry());
    }

    #[DataProvider('absentLine2')]
    public function testASecondLineThatIsAbsentOrBlankIsNull(array $override, array $drop)
    {
        $fields = array_diff_key($this->address($override), array_flip($drop));

        $this->assertNull(ShippingAddress::fromArray($fields)->getLine2());
    }

    public static function absentLine2(): array
    {
        return [
            'not sent' => [[], ['line2']],
            'null' => [['line2' => null], []],
            'empty' => [['line2' => ''], []],
            'spaces' => [['line2' => '  '], []],
        ];
    }
}

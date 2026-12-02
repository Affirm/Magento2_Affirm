<?php
namespace Astound\Affirm\Test\Unit\Controller\Express;

use Astound\Affirm\Controller\Express\ShippingTotalsResponse;
use PHPUnit\Framework\TestCase;

class ShippingTotalsResponseTest extends TestCase
{
    private const OPTIONS = [[
        'shipping_type' => 'flatrate_flatrate',
        'shipping_label' => 'Flat Rate - Fixed',
        'shipping_amount' => 500,
        'tax_amount' => 164,
        'total' => 2864,
    ]];

    public function testToArrayIsTheBodyAffirmExpects()
    {
        $response = new ShippingTotalsResponse('000000017', 'USD', 2200, self::OPTIONS);

        $this->assertSame([
            'order_id' => '000000017',
            'currency' => 'USD',
            'subtotal' => 2200,
            'shipping_options' => self::OPTIONS,
        ], $response->toArray());
    }

    public function testCurrencyIsUppercased()
    {
        $response = new ShippingTotalsResponse('000000017', 'usd', 2200, self::OPTIONS);

        $this->assertSame('USD', $response->getCurrency());
        $this->assertSame('USD', $response->toArray()['currency']);
    }

    public function testGettersReturnWhatWasPassedIn()
    {
        $response = new ShippingTotalsResponse('000000017', 'USD', 2200, self::OPTIONS);

        $this->assertSame('000000017', $response->getOrderId());
        $this->assertSame(2200, $response->getSubtotal());
        $this->assertSame(self::OPTIONS, $response->getShippingOptions());
    }
}

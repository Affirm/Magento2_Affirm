<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Gateway\Http\Client\ClientService;
use Astound\Affirm\Model\Express\CheckoutReconciler;
use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\RegionResolution;
use Astound\Affirm\Model\Express\ShippingCalculation;
use Astound\Affirm\Model\Express\ShippingTotalsCalculator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;
use Magento\Payment\Gateway\Http\TransferInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use PHPUnit\Framework\TestCase;

class CheckoutReconcilerTest extends TestCase
{
    private const SHIPPING = [
        'name' => ['first' => 'Jane', 'last' => 'Doe'],
        'address' => ['line1' => '633 Folsom St', 'city' => 'San Francisco', 'state' => 'CA', 'zipcode' => '94107', 'country' => 'USA'],
    ];

    /** Calculator mock whose resolveCountryId maps Affirm's alpha-3 (and alpha-2) codes like Magento's country lookup */
    private function calculator(): ShippingTotalsCalculator
    {
        $calculator = $this->createMock(ShippingTotalsCalculator::class);
        $calculator->method('resolveCountryId')->willReturnCallback(
            fn($code) => ['USA' => 'US', 'US' => 'US', 'CAN' => 'CA', 'CA' => 'CA'][$code] ?? null
        );
        $calculator->method('resolveRegion')->willReturn(RegionResolution::found(12, 'California'));
        return $calculator;
    }

    private function reconciler($response, ?ShippingTotalsCalculator $calculator = null, bool $clientThrows = false): CheckoutReconciler
    {
        $factory = $this->createMock(TransferFactoryInterface::class);
        $factory->method('create')->willReturn($this->createMock(TransferInterface::class));
        $client = $this->createMock(ClientService::class);
        if ($clientThrows) {
            $client->method('placeRequest')->willThrowException(new \Exception('boom'));
        } else {
            $client->method('placeRequest')->willReturn($response);
        }
        return new CheckoutReconciler(
            $factory,
            $client,
            $calculator ?: $this->calculator(),
            $this->createMock(\Astound\Affirm\Logger\Logger::class)
        );
    }

    /**
     * @param int $collects How many times the totals are collected: twice on success (before the rates, then once the
     *        shipping method is set), once when the chosen rate is gone, never when the call fails earlier
     */
    private function quote(bool $rateExists = true, int $collects = 2): array
    {
        $shipping = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getShippingRateByCode', 'collectShippingRates', 'addData', 'setData'])
            ->getMock();
        $shipping->method('getShippingRateByCode')->willReturn($rateExists ? new \stdClass() : false);
        $billing = $this->createMock(Address::class);
        $quote = $this->createMock(Quote::class);
        $quote->method('getIsVirtual')->willReturn(false);
        $quote->method('getShippingAddress')->willReturn($shipping);
        $quote->method('getBillingAddress')->willReturn($billing);
        $quote->expects($this->exactly($collects))->method('collectTotals');
        return [$quote, $shipping, $billing];
    }

    public function testStandardCheckoutIsLeftUntouched(): void
    {
        [$quote, $shipping, $billing] = $this->quote(true, 0);
        $calculator = $this->calculator();
        $calculator->expects($this->never())->method('applyAddress');
        $shipping->expects($this->never())->method('addData');
        $billing->expects($this->never())->method('addData');

        $this->reconciler(['checkout_status' => 'confirmed', 'shipping' => self::SHIPPING], $calculator)
            ->reconcile($quote, 'tok', 'USA');
    }

    public function testExpressCheckoutAppliesAddressShippingMethodAndRecollectsTotals(): void
    {
        [$quote, $shipping, $billing] = $this->quote();
        $calculator = $this->calculator();
        $calculator->expects($this->once())->method('applyAddress')->with($quote, $this->callback(
            fn($a) => $a->getLine1() === '633 Folsom St' && $a->getZipcode() === '94107' && $a->getCountry() === 'USA'
        ));
        // setCollectShippingRates() is a magic setter that also lands in setData(), so record every call
        $setData = [];
        $shipping->method('setData')->willReturnCallback(
            function ($key, $value = null) use (&$setData, $shipping) {
                $setData[$key] = $value;
                return $shipping;
            }
        );
        $billing->expects($this->once())->method('addData')->with($this->callback(
            fn($d) => $d['city'] === 'San Francisco' && $d['email'] === 'jane@example.com'
                && $d['country_id'] === 'US'
        ));
        $quote->expects($this->once())->method('setData')->with('customer_email', 'jane@example.com');

        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + self::SHIPPING,
            'billing' => ['email' => 'jane@example.com'] + self::SHIPPING,
        ], $calculator)->reconcile($quote, 'tok', 'USA');

        $this->assertSame('flatrate_flatrate', $setData['shipping_method'] ?? null);
    }

    public function testExpressResponseShapeFromAffirmWithoutBillingAddressOrShippingName(): void
    {
        [$quote, $shipping, $billing] = $this->quote();
        $calculator = $this->calculator();
        $setData = [];
        $shipping->method('setData')->willReturnCallback(
            function ($key, $value = null) use (&$setData, $shipping) {
                $setData[$key] = $value;
                return $shipping;
            }
        );
        $billing->expects($this->once())->method('addData')->with($this->callback(
            fn($d) => $d['firstname'] === 'Test' && $d['lastname'] === 'Profile'
                && $d['city'] === 'San Francisco' && $d['telephone'] === '+1-317-522-4242'
                && $d['country_id'] === 'US'
        ));

        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['name' => [], 'shipping_type' => 'tablerate_bestway'] + self::SHIPPING,
            'billing' => [
                'name' => ['full' => 'Test Profile', 'first' => 'Test', 'last' => 'Profile'],
                'email' => 'jane@example.com',
                'phone_number' => '+1-317-522-4242',
            ],
        ], $calculator)->reconcile($quote, 'tok', 'USA');

        // The option the shopper chose in Affirm is the one applied to the quote
        $this->assertSame('tablerate_bestway', $setData['shipping_method'] ?? null);
        // Affirm puts the phone under billing only, so the shipping address takes it from there
        $this->assertSame('+1-317-522-4242', $setData['telephone'] ?? null);
    }

    public function testShippingPhoneIsKeptWhenAffirmReturnsOne(): void
    {
        [$quote, $shipping] = $this->quote();
        $setData = [];
        $shipping->method('setData')->willReturnCallback(
            function ($key, $value = null) use (&$setData, $shipping) {
                $setData[$key] = $value;
                return $shipping;
            }
        );

        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['phone_number' => '+1-555-000-1111', 'shipping_type' => 'flatrate_flatrate']
                + self::SHIPPING,
            'billing' => ['phone_number' => '+1-317-522-4242'] + self::SHIPPING,
        ], $this->calculator())->reconcile($quote, 'tok', 'USA');

        $this->assertSame('+1-555-000-1111', $setData['telephone'] ?? null);
    }

    public function testUnusableShippingAddressThrowsWithTheCalculatorsMessage(): void
    {
        [$quote] = $this->quote(true, 0);
        $calculator = $this->calculator();
        $calculator->method('applyAddress')->willReturn(
            ShippingCalculation::failed(Errors::UNSUPPORTED_SHIPPING_ZONE, 'Shipping to this country is not supported')
        );
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(
            'The shipping address from Affirm cannot be used: Shipping to this country is not supported'
        );
        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + self::SHIPPING,
        ], $calculator)->reconcile($quote, 'tok', 'USA');
    }

    public function testExpressCheckoutWithoutAShippingMethodThrows(): void
    {
        [$quote] = $this->quote(true, 0);
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Affirm did not return a shipping method');
        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => self::SHIPPING,
        ], $this->calculator())->reconcile($quote, 'tok', 'USA');
    }

    public function testReadCheckoutFailureThrows(): void
    {
        [$quote] = $this->quote(true, 0);
        $this->expectException(LocalizedException::class);
        $this->reconciler([], null, true)->reconcile($quote, 'tok', 'USA');
    }

    public function testEmptyReadCheckoutResponseThrows(): void
    {
        [$quote] = $this->quote(true, 0);
        $this->expectException(LocalizedException::class);
        $this->reconciler(['status_code' => 400])->reconcile($quote, 'tok', 'USA');
    }

    public function testUnavailableShippingMethodThrowsWithoutRecollectingTotals(): void
    {
        [$quote] = $this->quote(false, 1);
        $this->expectException(LocalizedException::class);
        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'gone_gone'] + self::SHIPPING,
        ])->reconcile($quote, 'tok', 'USA');
    }

    public function testBillingCountryIsConvertedFromAffirmAlpha3ToMagentoCountryId(): void
    {
        [$quote, $shipping, $billing] = $this->quote();
        $billing->expects($this->once())->method('addData')->with($this->callback(
            fn($d) => $d['country_id'] === 'CA'
        ));
        $canadian = [
            'name' => ['first' => 'Jane', 'last' => 'Doe'],
            'address' => ['line1' => '1 Yonge St', 'city' => 'Toronto', 'state' => 'ON', 'zipcode' => 'M5E 1E5', 'country' => 'CAN'],
        ];

        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + $canadian,
            'billing' => $canadian,
        ])->reconcile($quote, 'tok', 'CAN');
    }

    public function testUnknownBillingCountryThrowsBeforeTouchingTheBillingAddress(): void
    {
        [$quote, $shipping, $billing] = $this->quote(true, 1);
        $billing->expects($this->never())->method('addData');
        $nowhere = ['address' => ['line1' => '1 Main St', 'city' => 'X', 'state' => 'Y', 'zipcode' => '1', 'country' => 'ZZZ']];

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unknown country');
        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + self::SHIPPING,
            'billing' => $nowhere,
        ])->reconcile($quote, 'tok', 'USA');
    }

    public function testBillingGetsTheRegionIdAndName(): void
    {
        [$quote, $shipping, $billing] = $this->quote();
        $billing->expects($this->once())->method('addData')->with($this->callback(
            fn($d) => $d['region_id'] === 12 && $d['region'] === 'California'
        ));

        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + self::SHIPPING,
            'billing' => self::SHIPPING,
        ])->reconcile($quote, 'tok', 'USA');
    }

    public function testBillingStateThatIsNotARegionOfTheCountryThrowsBeforeTouchingTheBillingAddress(): void
    {
        [$quote, $shipping, $billing] = $this->quote(true, 1);
        $billing->expects($this->never())->method('addData');
        $calculator = $this->createMock(ShippingTotalsCalculator::class);
        $calculator->method('resolveCountryId')->willReturn('US');
        $calculator->method('resolveRegion')->willReturn(
            RegionResolution::failed(Errors::INVALID_SHIPPING_ADDRESS, 'Unknown state for this country', ['shipping.state'])
        );

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unknown state for this country');
        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + self::SHIPPING,
            'billing' => self::SHIPPING,
        ], $calculator)->reconcile($quote, 'tok', 'USA');
    }

    public function testVirtualQuoteWithoutAUsableBillingAddressThrows(): void
    {
        $billing = $this->createMock(Address::class);
        $billing->expects($this->never())->method('addData');
        $quote = $this->createMock(Quote::class);
        $quote->method('getIsVirtual')->willReturn(true);
        $quote->method('getBillingAddress')->willReturn($billing);
        $quote->expects($this->never())->method('collectTotals');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('billing address');
        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
        ])->reconcile($quote, 'tok', 'USA');
    }

    public function testNameWithoutALastNameLeavesOutTheLastName(): void
    {
        [$quote, $shipping, $billing] = $this->quote();
        $billing->expects($this->once())->method('addData')->with($this->callback(
            fn($d) => $d['firstname'] === 'Cher' && !array_key_exists('lastname', $d)
        ));

        $this->reconciler([
            'checkout_status' => 'confirmed',
            'merchant' => ['checkout_variant' => 'express'],
            'shipping' => ['shipping_type' => 'flatrate_flatrate'] + self::SHIPPING,
            'billing' => ['name' => ['first' => 'Cher']] + self::SHIPPING,
        ])->reconcile($quote, 'tok', 'USA');
    }
}

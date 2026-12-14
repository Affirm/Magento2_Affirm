<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Helper\Currency;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\ShippingAddress;
use Astound\Affirm\Model\Express\ShippingTotalsCalculator;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\CountryFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Directory\Model\RegionFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShippingTotalsCalculatorTest extends TestCase
{
    /**
     * @param string|null $countryId Country the code resolves to (null = unknown country)
     * @param bool $regionKnown Whether the state matches a region of that country
     * @param bool $regionRequired Whether Magento requires a region for that country
     * @param \ArrayObject|null $stateLookups Collects the state strings the region is looked up by
     * @param \ArrayObject|null $countryLookups Collects the country codes the country is looked up by
     * @param bool $countryLookupThrows Whether the country lookup throws, as Magento's does for a code that is not
     *                                  2 or 3 characters long
     * @param Logger|null $logger
     */
    private function calculator(
        ?string $countryId = 'US',
        bool $regionKnown = true,
        bool $regionRequired = true,
        ?\ArrayObject $stateLookups = null,
        ?\ArrayObject $countryLookups = null,
        bool $countryLookupThrows = false,
        ?Logger $logger = null
    ): ShippingTotalsCalculator {
        $countryLookups = $countryLookups ?? new \ArrayObject();
        $country = new class($countryId, $countryLookups, $countryLookupThrows) extends DataObject {
            private $lookups;
            private $throws;

            public function __construct($id, \ArrayObject $lookups, $throws)
            {
                parent::__construct(['country_id' => $id]);
                $this->lookups = $lookups;
                $this->throws = $throws;
            }

            public function loadByCode($code)
            {
                $this->lookups[] = $code;
                if ($this->throws) {
                    throw new LocalizedException(__('Invalid country code: %1', $code));
                }
                return $this;
            }
        };
        $countryFactory = $this->createMock(CountryFactory::class);
        $countryFactory->method('create')->willReturn($country);

        $stateLookups = $stateLookups ?? new \ArrayObject();
        $region = new class($regionKnown, $stateLookups) extends DataObject {
            private $lookups;

            public function __construct($known, \ArrayObject $lookups)
            {
                parent::__construct($known ? ['id' => 12, 'name' => 'California'] : []);
                $this->lookups = $lookups;
            }

            public function loadByCode($code, $countryId)
            {
                $this->lookups[] = $code;
                return $this;
            }

            public function loadByName($name, $countryId)
            {
                $this->lookups[] = $name;
                return $this;
            }
        };
        $regionFactory = $this->createMock(RegionFactory::class);
        $regionFactory->method('create')->willReturn($region);

        $directoryHelper = $this->createMock(DirectoryHelper::class);
        $directoryHelper->method('isRegionRequired')->willReturn($regionRequired);

        return new ShippingTotalsCalculator(
            $countryFactory,
            $regionFactory,
            new Currency(),
            $directoryHelper,
            $logger ?? $this->createMock(Logger::class)
        );
    }

    /**
     * A billing address that keeps what is set on it, like the quote's own
     */
    private function billingAddress(): Address
    {
        return $this->getMockBuilder(Address::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
    }

    private function quote(
        string $allowedCountries = 'US,CA',
        array $rates = [],
        ?\ArrayObject $callLog = null,
        array $items = []
    ): Quote {
        $store = $this->createMock(Store::class);
        $store->method('getConfig')->willReturn($allowedCountries);
        // Only the rate collection is mocked: the shipping method and the other magic getters/setters are real
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroupedAllShippingRates', 'collectShippingRates'])
            ->getMock();
        $address->method('getGroupedAllShippingRates')->willReturn($rates ? [$rates] : []);
        $quote = $this->createMock(Quote::class);
        if ($callLog) {
            $quote->method('collectTotals')->willReturnCallback(function () use ($callLog, $quote) {
                $callLog[] = 'collectTotals';
                return $quote;
            });
            $address->method('collectShippingRates')->willReturnCallback(function () use ($callLog, $address) {
                $callLog[] = 'collectShippingRates';
                return $address;
            });
        }
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getBillingAddress')->willReturn($this->billingAddress());
        $quote->method('getStore')->willReturn($store);
        $quote->method('getAllItems')->willReturn($items);
        return $quote;
    }

    /**
     * @param array $override Fields to replace in the default address
     */
    private function shipping(array $override = []): ShippingAddress
    {
        return ShippingAddress::fromArray($override + [
            'line1' => '1 Main',
            'city' => 'SF',
            'state' => 'CA',
            'zipcode' => '94105',
            'country' => 'USA',
        ]);
    }

    public function testNoRatesReturnsShippingMethodUnavailable()
    {
        $calculation = $this->calculator()->calculate($this->quote(), $this->shipping(), 'USD');

        $this->assertTrue($calculation->hasErrors());
        $this->assertSame([], $calculation->getOptions());
        $this->assertSame(
            [
                'error_code' => Errors::SHIPPING_METHOD_UNAVAILABLE,
                'message' => 'No shipping options available for this address',
            ],
            $calculation->getError()
        );
    }

    /**
     * The shopper's own address and shipping method, as they are on the quote before the calculation.
     */
    private function shoppersAddress(): array
    {
        return [
            'street' => ['1 Home St', 'Apt 2'],
            'city' => 'Toronto',
            'postcode' => 'M5V 1A1',
            'country_id' => 'CA',
            'region' => 'Ontario',
            'region_id' => 74,
            'shipping_method' => 'freeshipping_freeshipping',
        ];
    }

    /**
     * Put the shopper's address on the quote and return what the address stores for each field (Magento keeps the
     * street as one string, so this is not simply the array that was given).
     */
    private function giveShoppersAddress(Quote $quote): array
    {
        $address = $quote->getShippingAddress();
        $address->addData($this->shoppersAddress());

        $stored = [];
        foreach (array_keys($this->shoppersAddress()) as $field) {
            $stored[$field] = $address->getData($field);
        }
        return $stored;
    }

    private function assertAddressIs(array $expected, Quote $quote): void
    {
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $quote->getShippingAddress()->getData($field), $field);
        }
    }

    public function testShoppersAddressAndShippingMethodAreRestoredAfterTheOptionsAreCalculated()
    {
        $rates = [
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
            new DataObject(['carrier' => 'tablerate', 'method' => 'bestway', 'carrier_title' => 'Best Way']),
        ];
        $quote = $this->quote('US,CA', $rates);
        $stored = $this->giveShoppersAddress($quote);

        $calculation = $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertCount(2, $calculation->getOptions());
        $this->assertAddressIs($stored, $quote);
    }

    public function testBillingAddressIsTheShippingAddressDuringTheCalculationAndRestoredAfterwards()
    {
        $rates = [new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate'])];
        $quote = $this->quote('US,CA', $rates);
        $billing = $quote->getBillingAddress();
        $billing->addData(['city' => 'Toronto', 'postcode' => 'M5V 1A1', 'country_id' => 'CA', 'region_id' => 74]);
        $seen = [];
        $quote->method('collectTotals')->willReturnCallback(function () use ($quote, $billing, &$seen) {
            $seen[] = [$billing->getData('city'), $billing->getData('postcode'), $billing->getData('region_id')];
            return $quote;
        });

        $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertNotEmpty($seen);
        // Collected on Affirm's address, so tax based on the billing address agrees with the shipping one; the last
        // collection is the restore and sees the shopper's own billing address again
        $this->assertSame($seen[0], [$this->shipping()->getCity(), $this->shipping()->getZipcode(), $seen[0][2]]);
        $this->assertSame(['Toronto', 'M5V 1A1', 74], end($seen));
        $this->assertSame('Toronto', $billing->getData('city'));
    }

    public function testShoppersAddressIsRestoredWhenTheCalculationFails()
    {
        // No rates for Affirm's address: the calculation stops after Affirm's address was written onto the quote
        $quote = $this->quote();
        $stored = $this->giveShoppersAddress($quote);

        $calculation = $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertTrue($calculation->hasErrors());
        $this->assertAddressIs($stored, $quote);
    }

    public function testUnavailableItemStopsTheCalculationBeforeAnyPerMethodCollection()
    {
        $rates = [
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
            new DataObject(['carrier' => 'tablerate', 'method' => 'bestway', 'carrier_title' => 'Best Way']),
        ];
        $callLog = new \ArrayObject();
        $quote = $this->quote('US,CA', $rates, $callLog, [new DataObject(['has_error' => true])]);

        $calculation = $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertSame(Errors::INVENTORY_UNAVAILABLE, $calculation->getError()['error_code']);
        // Only the collection before the rates and the one that restores the shopper's address: none per method
        $this->assertSame(
            ['collectTotals', 'collectShippingRates', 'collectTotals'],
            $callLog->getArrayCopy()
        );
    }

    public function testEachShippingMethodIsCollectedOnceBesideTheCollectionsBeforeAndAfter()
    {
        $rates = [
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
            new DataObject(['carrier' => 'tablerate', 'method' => 'bestway', 'carrier_title' => 'Best Way']),
        ];
        $callLog = new \ArrayObject();

        $this->calculator()->calculate($this->quote('US,CA', $rates, $callLog), $this->shipping(), 'USD');

        $this->assertSame(
            ['collectTotals', 'collectShippingRates', 'collectTotals', 'collectTotals', 'collectTotals'],
            $callLog->getArrayCopy()
        );
    }

    /**
     * A quote whose coupon works as Magento's does: collecting the totals clears it when the coupon is not valid
     * for the shipping method on the address.
     *
     * @param string[] $validMethods Shipping methods the coupon is valid for
     * @param string $couponCode
     * @param array $appliedCoupons Collects the coupon code each collection ran with (null when it ran without)
     */
    private function couponQuote(array $validMethods, string $couponCode, \ArrayObject $appliedCoupons): Quote
    {
        $store = $this->createMock(Store::class);
        $store->method('getConfig')->willReturn('US,CA');
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroupedAllShippingRates', 'collectShippingRates'])
            ->getMock();
        $address->method('getGroupedAllShippingRates')->willReturn([[
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
            new DataObject(['carrier' => 'tablerate', 'method' => 'bestway', 'carrier_title' => 'Best Way']),
        ]]);
        // Only the collection and what it reaches is mocked: the coupon code and the other magic accessors are real
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['collectTotals', 'getShippingAddress', 'getBillingAddress', 'getStore', 'getAllItems'])
            ->getMock();
        $quote->method('collectTotals')->willReturnCallback(
            function () use ($quote, $address, $validMethods, $appliedCoupons) {
                $appliedCoupons[] = $quote->getCouponCode();
                if ($quote->getCouponCode() && !in_array($address->getShippingMethod(), $validMethods, true)) {
                    $quote->setCouponCode('');
                }
                return $quote;
            }
        );
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getBillingAddress')->willReturn($this->billingAddress());
        $quote->method('getStore')->willReturn($store);
        $quote->method('getAllItems')->willReturn([]);
        $quote->setCouponCode($couponCode);
        return $quote;
    }

    public function testEveryOptionIsCollectedWithTheQuotesCouponEvenIfAnEarlierCollectionClearedIt()
    {
        // The coupon is only valid for the second method: the collections before and for the first method clear it
        $appliedCoupons = new \ArrayObject();
        $quote = $this->couponQuote(['tablerate_bestway'], 'SAVE15', $appliedCoupons);

        $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        // Rates, flatrate, bestway, and the collection that restores the shopper's address
        $this->assertSame(['SAVE15', 'SAVE15', 'SAVE15', 'SAVE15'], $appliedCoupons->getArrayCopy());
    }

    public function testTheShoppersCouponIsRestoredAfterTheOptionsAreCalculated()
    {
        // The coupon is valid for the shopper's own method only: the collections for Affirm's address and for each
        // option clear it, and the one that puts the shopper's address back must find it again
        $quote = $this->couponQuote(['freeshipping_freeshipping'], 'SAVE15', new \ArrayObject());
        $this->giveShoppersAddress($quote);

        $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertSame('SAVE15', $quote->getCouponCode());
    }

    public function testAQuoteWithoutACouponStaysWithoutOne()
    {
        $quote = $this->couponQuote([], '', new \ArrayObject());

        $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertEmpty($quote->getCouponCode());
    }

    /**
     * A cart rule on the zip: the shopper's own address (empty) gets no discount, Affirm's address does
     */
    private function zipRuleQuote(): Quote
    {
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroupedAllShippingRates', 'collectShippingRates'])
            ->getMock();
        $address->method('getGroupedAllShippingRates')->willReturn([[
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
        ]]);
        $store = $this->createMock(Store::class);
        $store->method('getConfig')->willReturn('US,CA');
        // Real magic getters and setters: the collection is the only thing mocked
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['collectTotals', 'getShippingAddress', 'getBillingAddress', 'getStore', 'getAllItems'])
            ->getMock();
        $quote->method('collectTotals')->willReturnCallback(function () use ($quote, $address) {
            $quote->setData('base_subtotal_with_discount', $address->getPostcode() === '94105' ? 645.59 : 806.99);
            return $quote;
        });
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getBillingAddress')->willReturn($this->billingAddress());
        $quote->method('getStore')->willReturn($store);
        $quote->method('getAllItems')->willReturn([]);

        return $quote;
    }

    public function testSubtotalIsTheAmountAfterDiscountsForAffirmsAddress()
    {
        $calculation = $this->calculator()->calculate($this->zipRuleQuote(), $this->shipping(), 'USD');

        $this->assertSame(64559, $calculation->getSubtotal());
    }

    public function testASubtotalThatDependsOnTheAddressIsLogged()
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->stringContains('subtotal mismatch'),
            ['subtotal_for_affirm_address' => 64559, 'subtotal_for_shopper_address' => 80699]
        );

        $this->calculator('US', true, true, null, null, false, $logger)
            ->calculate($this->zipRuleQuote(), $this->shipping(), 'USD');
    }

    public function testNothingIsLoggedWhenTheSubtotalIsTheSameForBothAddresses()
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->never())->method('warning');

        $this->calculator('US', true, true, null, null, false, $logger)
            ->calculate($this->quote(), $this->shipping(), 'USD');
    }

    public function testSubtotalDoesNotTakeTheShippingDiscountOffAgain()
    {
        // 100 of items less a 10 item discount and a 4 shipping discount: Magento's subtotal with discount is 86, and
        // the shipping amount of each option is already after the 4, so the subtotal reported is the 90 of the items
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroupedAllShippingRates', 'collectShippingRates'])
            ->getMock();
        $address->method('getGroupedAllShippingRates')->willReturn([[
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
        ]]);
        $store = $this->createMock(Store::class);
        $store->method('getConfig')->willReturn('US,CA');
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['collectTotals', 'getShippingAddress', 'getBillingAddress', 'getStore', 'getAllItems'])
            ->getMock();
        $quote->method('collectTotals')->willReturnCallback(function () use ($quote, $address) {
            $quote->setData('base_subtotal_with_discount', 86.0);
            $address->setData('base_shipping_discount_amount', 4.0);
            return $quote;
        });
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getBillingAddress')->willReturn($this->billingAddress());
        $quote->method('getStore')->willReturn($store);
        $quote->method('getAllItems')->willReturn([]);

        $calculation = $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertSame(9000, $calculation->getSubtotal());
    }

    public function testAmountsAreInTheBaseCurrencyWhenTheQuoteCurrencyIsAnother()
    {
        // Base USD, quote CAD at 1.35: the checkout init sends base amounts, and Affirm compares the subtotal of the
        // response with the one it was sent, so the response must be in base too
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroupedAllShippingRates', 'collectShippingRates'])
            ->getMock();
        $address->method('getGroupedAllShippingRates')->willReturn([[
            new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']),
        ]]);
        $address->addData([
            'base_shipping_amount' => 10.0,
            'shipping_amount' => 13.5,
            'base_tax_amount' => 5.0,
            'tax_amount' => 6.75,
        ]);
        $store = $this->createMock(Store::class);
        $store->method('getConfig')->willReturn('US,CA');
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['collectTotals', 'getShippingAddress', 'getBillingAddress', 'getStore', 'getAllItems'])
            ->getMock();
        $quote->method('collectTotals')->willReturn($quote);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getBillingAddress')->willReturn($this->billingAddress());
        $quote->method('getStore')->willReturn($store);
        $quote->method('getAllItems')->willReturn([]);
        $quote->setData([
            'base_subtotal_with_discount' => 100.0,
            'subtotal_with_discount' => 135.0,
            'base_grand_total' => 115.0,
            'grand_total' => 155.25,
        ]);

        $calculation = $this->calculator()->calculate($quote, $this->shipping(), 'CAD');

        $option = $calculation->getOptions()[0];
        $this->assertSame(10000, $calculation->getSubtotal());
        $this->assertSame([1000, 500, 11500], [$option['shipping_amount'], $option['tax_amount'], $option['total']]);
    }

    #[DataProvider('shippingAmounts')]
    public function testShippingAmountIsTheAmountAfterShippingDiscounts(
        float $shippingAmount,
        float $shippingDiscount,
        int $expectedMinorUnits
    ) {
        $rate = new DataObject(['carrier' => 'flatrate', 'method' => 'flatrate', 'carrier_title' => 'Flat Rate']);
        $quote = $this->quote('US,CA', [$rate]);
        $quote->getShippingAddress()->addData([
            'base_shipping_amount' => $shippingAmount,
            'base_shipping_discount_amount' => $shippingDiscount,
        ]);

        $calculation = $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertSame($expectedMinorUnits, $calculation->getOptions()[0]['shipping_amount']);
    }

    public static function shippingAmounts(): array
    {
        return [
            'no discount' => [5.0, 0.0, 500],
            'part of the shipping discounted' => [5.0, 2.0, 300],
            'all of the shipping discounted' => [5.0, 5.0, 0],
            'discount larger than the amount never goes below zero' => [5.0, 6.0, 0],
        ];
    }

    public function testTotalsAreCollectedBeforeTheShippingRates()
    {
        $callLog = new \ArrayObject();

        $this->calculator()->calculate($this->quote('US,CA', [], $callLog), $this->shipping(), 'USD');

        // The last collectTotals is the one that puts the shopper's address back
        $this->assertSame(
            ['collectTotals', 'collectShippingRates', 'collectTotals'],
            $callLog->getArrayCopy()
        );
    }

    public function testTheFirstCollectionRunsWithoutTheShoppersShippingMethod()
    {
        // Cart rules on the shipping method must not be worked out for the method the shopper had selected
        $quote = $this->quote('US,CA');
        $address = $quote->getShippingAddress();
        $address->setShippingMethod('flatrate_flatrate');
        $address->setCollectShippingRates(false);
        $seen = new \ArrayObject();
        $quote->method('collectTotals')->willReturnCallback(
            function () use ($address, $seen, $quote) {
                $seen[] = [$address->getShippingMethod(), $address->getCollectShippingRates()];
                return $quote;
            }
        );

        $this->calculator()->calculate($quote, $this->shipping(), 'USD');

        $this->assertSame(['', true], $seen[0]);
        // and the shopper's method is back once the calculation is over
        $this->assertSame('flatrate_flatrate', $address->getShippingMethod());
    }

    public function testUnknownCountryReturnsInvalidAddress()
    {
        $calculation = $this->calculator(null)->calculate($this->quote(), $this->shipping(), 'USD');

        $this->assertTrue($calculation->hasErrors());
        $this->assertSame(
            [
                'error_code' => Errors::INVALID_SHIPPING_ADDRESS,
                'message' => 'Unknown country',
                'fields' => ['shipping.country'],
            ],
            $calculation->getError()
        );
    }

    public function testCountryCodeMagentoCannotLookUpReturnsInvalidAddress()
    {
        // Magento's lookup throws for a name or an empty value instead of finding nothing
        $calculator = $this->calculator('US', true, true, null, null, true);
        $shipping = $this->shipping(['country' => 'United States']);

        $calculation = $calculator->calculate($this->quote(), $shipping, 'USD');

        $this->assertTrue($calculation->hasErrors());
        $this->assertSame(
            [
                'error_code' => Errors::INVALID_SHIPPING_ADDRESS,
                'message' => 'Unknown country',
                'fields' => ['shipping.country'],
            ],
            $calculation->getError()
        );
    }

    public function testDisallowedCountryReturnsUnsupportedZone()
    {
        $calculation = $this->calculator('MX')->calculate($this->quote(), $this->shipping(), 'USD');

        $this->assertTrue($calculation->hasErrors());
        $this->assertSame(
            [
                'error_code' => Errors::UNSUPPORTED_SHIPPING_ZONE,
                'message' => 'Shipping to this country is not supported',
                'fields' => ['shipping.country'],
            ],
            $calculation->getError()
        );
    }

    public function testUnknownStateInACountryThatRequiresARegionReturnsInvalidAddress()
    {
        $calculator = $this->calculator('US', false, true);

        $calculation = $calculator->calculate($this->quote(), $this->shipping(), 'USD');

        $this->assertTrue($calculation->hasErrors());
        $this->assertSame(
            [
                'error_code' => Errors::INVALID_SHIPPING_ADDRESS,
                'message' => 'Unknown state for this country',
                'fields' => ['shipping.state'],
            ],
            $calculation->getError()
        );
    }

    public function testUnknownStateInACountryWithoutRegionsIsAccepted()
    {
        $calculator = $this->calculator('US', false, false);

        $calculation = $calculator->calculate($this->quote(), $this->shipping(), 'USD');

        // Past the address checks: the only thing left to fail here is that the test quote has no shipping rates
        $this->assertSame(
            Errors::SHIPPING_METHOD_UNAVAILABLE,
            $calculation->getError()['error_code']
        );
    }

    public function testCountryIsTrimmedBeforeTheCountryLookup()
    {
        $lookups = new \ArrayObject();
        $calculator = $this->calculator('US', true, true, null, $lookups);

        $calculator->calculate($this->quote(), $this->shipping(['country' => ' USA ']), 'USD');

        $this->assertSame(['USA'], $lookups->getArrayCopy());
    }

    public function testStateIsTrimmedBeforeTheRegionLookup()
    {
        $lookups = new \ArrayObject();
        $calculator = $this->calculator('US', true, true, $lookups);

        $calculator->calculate($this->quote(), $this->shipping(['state' => ' CA ']), 'USD');

        $this->assertSame(['CA'], $lookups->getArrayCopy());
    }

    public function testKnownStateIsAcceptedEvenWhenTheCountryRequiresARegion()
    {
        $calculator = $this->calculator('US', true, true);

        $calculation = $calculator->calculate($this->quote(), $this->shipping(), 'USD');

        $this->assertSame(
            Errors::SHIPPING_METHOD_UNAVAILABLE,
            $calculation->getError()['error_code']
        );
    }

    #[DataProvider('shippingLabels')]
    public function testShippingLabelJoinsTheTitlesWithoutAlteringThem(
        string $carrierTitle,
        string $methodTitle,
        string $expected
    ) {
        $rate = new DataObject([
            'carrier' => 'flatrate',
            'method' => 'flatrate',
            'carrier_title' => $carrierTitle,
            'method_title' => $methodTitle,
        ]);

        $calculation = $this->calculator()->calculate(
            $this->quote('US,CA', [$rate]),
            $this->shipping(),
            'USD'
        );

        $this->assertFalse($calculation->hasErrors());
        $this->assertSame($expected, $calculation->getOptions()[0]['shipping_label']);
    }

    public static function shippingLabels(): array
    {
        return [
            'both titles' => ['Flat Rate', 'Fixed', 'Flat Rate - Fixed'],
            'empty method title' => ['Flat Rate', '', 'Flat Rate'],
            'empty carrier title' => ['', 'Fixed', 'Fixed'],
            'trailing hyphen is kept' => ['Store', 'Pickup -', 'Store - Pickup -'],
            'leading hyphen is kept' => ['- Store', 'Pickup', '- Store - Pickup'],
        ];
    }
}

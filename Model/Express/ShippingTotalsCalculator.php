<?php
namespace Astound\Affirm\Model\Express;

use Astound\Affirm\Helper\Currency;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\CountryFactory;
use Magento\Directory\Model\RegionFactory;
use Magento\Framework\Exception\LocalizedException;

/**
 * Computes shipping options and per-option totals for a quote and an Affirm shipping address.
 *
 * Amounts are in the store's base currency, like everything the checkout init sends to Affirm (items, discounts and
 * metadata.subtotal come from the base amounts of the quote): Affirm compares the subtotal of the response with the
 * one it was sent, so they have to be in the same currency when the base and the quote currency differ.
 *
 * The quote is only mutated in memory and is NEVER saved: the shopper's persisted quote is unchanged. The shipping
 * address it works on is put back as it was before the calculation returns.
 */
class ShippingTotalsCalculator
{
    /** Shipping address fields the calculation overwrites and restores */
    private const ADDRESS_FIELDS = [
        'street',
        'city',
        'postcode',
        'country_id',
        'region',
        'region_id',
        'shipping_method',
    ];

    /** Billing address fields the calculation overwrites and restores */
    private const BILLING_FIELDS = ['street', 'city', 'postcode', 'country_id', 'region', 'region_id'];

    /** @var CountryFactory */
    private $countryFactory;

    /** @var RegionFactory */
    private $regionFactory;

    /** @var Currency */
    private $currencyHelper;

    /** @var DirectoryHelper */
    private $directoryHelper;

    /** @var AffirmLoggerInterface */
    private $logger;

    public function __construct(
        CountryFactory $countryFactory,
        RegionFactory $regionFactory,
        Currency $currencyHelper,
        DirectoryHelper $directoryHelper,
        AffirmLoggerInterface $logger
    ) {
        $this->logger = $logger;
        $this->countryFactory = $countryFactory;
        $this->regionFactory = $regionFactory;
        $this->directoryHelper = $directoryHelper;
        $this->currencyHelper = $currencyHelper;
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @param ShippingAddress $shipping The address Affirm sent
     * @param string $currency
     * @return ShippingCalculation The shipping options, or INVALID_SHIPPING_ADDRESS / UNSUPPORTED_SHIPPING_ZONE /
     *                             SHIPPING_METHOD_UNAVAILABLE / INVENTORY_UNAVAILABLE as an error
     */
    public function calculate($quote, ShippingAddress $shipping, $currency)
    {
        // Affirm's address and every shipping method tried are written onto the shopper's own quote address to get
        // rates and totals, so what the address held is put back afterwards, whatever the outcome: the quote ends as
        // it started and nothing saved from it later can carry Affirm's address.
        // The coupon is on the quote, not the address. Magento clears it when a collection finds that no address
        // qualifies for it (a rule limited to a shipping method or a region), and every later collection then runs
        // without it. So it is put back before each collection, and the shopper's quote ends with its own coupon.
        $address = $quote->getShippingAddress();
        $original = $this->captureAddress($address);
        $billing = $quote->getBillingAddress();
        $originalBilling = $this->capture($billing, self::BILLING_FIELDS);
        $couponCode = $quote->getCouponCode();
        try {
            $calculation = $this->calculateForAddress($quote, $address, $shipping, $currency, $couponCode);
        } finally {
            $this->restoreAddress($quote, $address, $original, $couponCode, $billing, $originalBilling);
        }
        if (!$calculation->hasErrors()) {
            $this->warnOfAddressDependentSubtotal($quote, $currency, $calculation->getSubtotal());
        }
        return $calculation;
    }

    /**
     * Affirm compares the subtotal of the response with the one sent when the checkout was created, which was taken
     * with the shopper's own address, and also needs each option's total to add up to the response's subtotal, which
     * is taken with Affirm's address. When a cart rule applies only to some countries, regions or zips the two
     * differ and Affirm rejects the response, so say why in the log. The quote is back on the shopper's address here.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param string $currency
     * @param int $subtotal The subtotal returned for Affirm's address, in minor units
     */
    private function warnOfAddressDependentSubtotal($quote, $currency, $subtotal)
    {
        $shoppersSubtotal = $this->subtotalAfterDiscounts($quote, $currency);
        if ($shoppersSubtotal !== $subtotal) {
            $this->logger->warning(
                'Affirm express shipping-totals: a cart rule gives a different subtotal for the shipping address than '
                . 'for the shopper\'s own, so Affirm will reject the response as a subtotal mismatch',
                ['subtotal_for_affirm_address' => $subtotal, 'subtotal_for_shopper_address' => $shoppersSubtotal]
            );
        }
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address
     * @param ShippingAddress $shipping The address Affirm sent
     * @param string $currency
     * @param string|null $couponCode The quote's coupon code before the calculation
     * @return ShippingCalculation
     */
    private function calculateForAddress($quote, $address, ShippingAddress $shipping, $currency, $couponCode)
    {
        $addressFailure = $this->applyAddress($quote, $shipping);
        if ($addressFailure !== null) {
            return $addressFailure;
        }

        // Affirm does not send a billing address with the shipping details. When tax is based on the billing address
        // the quote's own one would decide it here, but confirmation uses the shipping address when Affirm returns no
        // billing street, so the same address is used here and the total the shopper accepts is the one authorized.
        $quote->getBillingAddress()->addData($this->capture($address, self::BILLING_FIELDS));

        $rates = $this->fetchRatesForAddress($quote, $address, $couponCode);
        if (!$rates) {
            return ShippingCalculation::failed(
                Errors::SHIPPING_METHOD_UNAVAILABLE,
                'No shipping options available for this address'
            );
        }

        // Item errors are set when the totals are collected, which fetching the rates just did, and they do not depend
        // on the shipping method. So stock is checked once, before any of the per-method collections below.
        $stockFailure = $this->checkStock($quote);
        if ($stockFailure !== null) {
            return $stockFailure;
        }
        // Read now, while Affirm's address is on the quote: calculate() puts the shopper's own address back before it
        // returns, and a cart rule conditioned on country, region or zip would give a different subtotal for it than
        // for the options priced above.
        $subtotal = $this->subtotalAfterDiscounts($quote, $currency);
        return $this->calculateOptions($quote, $address, $rates, $currency, $couponCode, $subtotal);
    }

    /**
     * Affirm gets one option per shipping method, each with its own shipping amount, tax and total. All three depend
     * on the selected method, so every rate is selected on the quote and the totals re-collected for it. This only
     * changes the in-memory quote; nothing is saved. The rates are read only for their code and titles, which do not
     * change when the totals are collected again.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address
     * @param \Magento\Quote\Model\Quote\Address\Rate[] $rates
     * @param string $currency
     * @param string|null $couponCode The quote's coupon code before the calculation
     * @param int $subtotal Subtotal for Affirm's address, in minor units
     * @return ShippingCalculation
     */
    private function calculateOptions($quote, $address, array $rates, $currency, $couponCode, $subtotal)
    {
        $options = [];
        foreach ($rates as $rate) {
            $options[] = $this->constructShippingOption($quote, $address, $rate, $currency, $couponCode);
        }
        return ShippingCalculation::calculated($options, $subtotal);
    }

    /**
     * What the calculation writes onto the shipping address: the Affirm address (see applyAddress()) and the shipping
     * method selected for each option.
     *
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address
     * @return array Raw value of each of ADDRESS_FIELDS
     */
    private function captureAddress($address)
    {
        return $this->capture($address, self::ADDRESS_FIELDS);
    }

    /**
     * @param \Magento\Quote\Model\Quote\Address $address
     * @param string[] $fields
     * @return array Raw value of each field
     */
    private function capture($address, array $fields)
    {
        $original = [];
        foreach ($fields as $field) {
            $original[$field] = $address->getData($field);
        }
        return $original;
    }

    /**
     * Put the address back as captureAddress() found it and collect the totals again, so the quote's totals and
     * shipping rates are those of the shopper's own address.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address
     * @param array $original
     * @param string|null $couponCode The quote's coupon code before the calculation
     * @param \Magento\Quote\Model\Quote\Address $billing The quote's billing address
     * @param array $originalBilling Raw value of each of BILLING_FIELDS
     */
    private function restoreAddress($quote, $address, array $original, $couponCode, $billing, array $originalBilling)
    {
        foreach ($original as $field => $value) {
            $address->setData($field, $value);
        }
        foreach ($originalBilling as $field => $value) {
            $billing->setData($field, $value);
        }
        $address->setCollectShippingRates(true);
        $this->collectTotals($quote, $couponCode);
    }

    /**
     * Collect the totals again with the quote's own coupon applied. Without the coupon being put back first, a
     * collection that cleared it (see calculate()) would leave it off for this and every later one.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param string|null $couponCode
     */
    private function collectTotals($quote, $couponCode)
    {
        $quote->setCouponCode($couponCode);
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
    }

    /**
     * Item cost after item discounts, excluding tax and shipping, in minor units
     *
     * Affirm checks this against the subtotal it sent with the checkout (metadata.subtotal, also after discounts) and
     * against each option's total, which is built on the discounted amount; the undiscounted subtotal is rejected as a
     * mismatch.
     *
     * Magento's subtotal with discount also has the shipping discount taken off (the shipping discount collector adds
     * it to the discount amount and recomputes the subtotal with it), and each option's shipping amount is already
     * reduced by that discount (see shippingAmountAfterDiscount()). It is added back here so that subtotal, shipping
     * and tax add up to the total with a shipping discount too.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param string $currency
     * @return int
     */
    private function subtotalAfterDiscounts($quote, $currency)
    {
        $shippingDiscount = (float)$quote->getShippingAddress()->getBaseShippingDiscountAmount();

        return $this->currencyHelper->toMinorUnits(
            $quote->getBaseSubtotalWithDiscount() + $shippingDiscount,
            $currency
        );
    }

    /**
     * Collect the shipping rates for the address as it is now and keep the ones that can be offered: a carrier that
     * answered with an error message (down, no service to this address) is left out.
     *
     * The totals are collected first: they set the address weight, quantity, subtotal and free-shipping flag that the
     * carriers price on, so free-shipping cart rules, weight-based tables and thresholds see the new address.
     * They are collected with no shipping method selected and the rates flagged for collection: cart rule conditions
     * on the shipping method would otherwise decide free shipping and the shipping discount for the shopper's own
     * method, and the rates of their address would be priced with that. The method is put back by restoreAddress().
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address, already filled in
     * @param string|null $couponCode The quote's coupon code before the calculation
     * @return \Magento\Quote\Model\Quote\Address\Rate[] Flat list across carriers; empty when nothing is available
     */
    private function fetchRatesForAddress($quote, $address, $couponCode)
    {
        $address->setShippingMethod('');
        $address->setCollectShippingRates(true);
        $this->collectTotals($quote, $couponCode);
        // Collecting the totals asks the carriers for rates itself; this only does it when that did not happen
        $address->collectShippingRates();

        $rates = [];
        foreach ($address->getGroupedAllShippingRates() as $carrierRates) {
            foreach ($carrierRates as $rate) {
                if (!$rate->getErrorMessage()) {
                    $rates[] = $rate;
                }
            }
        }
        return $rates;
    }

    /**
     * Select the rate's shipping method on the quote, collect the totals for it and describe the result as one of
     * Affirm's shipping_options entries. This changes the in-memory quote (the selected method and its totals).
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address
     * @param \Magento\Quote\Model\Quote\Address\Rate $rate
     * @param string $currency
     * @param string|null $couponCode The quote's coupon code before the calculation
     * @return array { shipping_type, shipping_label, shipping_amount, tax_amount, total }, amounts in minor units
     */
    private function constructShippingOption($quote, $address, $rate, $currency, $couponCode)
    {
        $code = $rate->getCarrier() . '_' . $rate->getMethod();
        $address->setShippingMethod($code);
        $this->collectTotals($quote, $couponCode);

        return [
            'shipping_type' => $code,
            'shipping_label' => $this->buildLabel($rate),
            'shipping_amount' => $this->currencyHelper->toMinorUnits(
                $this->shippingAmountAfterDiscount($address),
                $currency
            ),
            'tax_amount' => $this->currencyHelper->toMinorUnits($address->getBaseTaxAmount(), $currency),
            'total' => $this->currencyHelper->toMinorUnits($quote->getBaseGrandTotal(), $currency),
        ];
    }

    /**
     * What the shopper pays for shipping once shipping discounts are applied. The address keeps the amount before
     * discounts and the discount separately, while the quote grand total (the option's total) already includes the
     * discount, so the two have to be combined for the option to add up.
     *
     * @param \Magento\Quote\Model\Quote\Address $address The quote's shipping address, totals collected
     * @return float In the store's base currency, never below zero
     */
    private function shippingAmountAfterDiscount($address)
    {
        return max(
            0.0,
            (float)$address->getBaseShippingAmount() - (float)$address->getBaseShippingDiscountAmount()
        );
    }

    /**
     * Carrier and method title joined with " - ". An empty title is left out; the titles themselves are the
     * merchant's text and are never trimmed.
     *
     * @param \Magento\Quote\Model\Quote\Address\Rate $rate
     * @return string
     */
    private function buildLabel($rate)
    {
        $titles = array_filter([(string)$rate->getCarrierTitle(), (string)$rate->getMethodTitle()], 'strlen');
        return implode(' - ', $titles);
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @param ShippingAddress $shipping
     * @return ShippingCalculation|null Null once the address is on the quote; otherwise the failed calculation
     */
    public function applyAddress($quote, ShippingAddress $shipping)
    {
        $result = $this->resolveCountry($quote, $shipping);
        if ($result->hasErrors()) {
            $error = $result->getError();
            return ShippingCalculation::failed($error['error_code'], $error['message'], $error['fields'] ?? []);
        }
        $countryId = $result->getCountryId();

        $regionResult = $this->resolveRegion($shipping, $countryId);
        if ($regionResult->hasErrors()) {
            $error = $regionResult->getError();
            return ShippingCalculation::failed($error['error_code'], $error['message'], $error['fields'] ?? []);
        }

        // Magento stores the street of a quote address as an array of lines: Affirm's line1, then line2 if it sent one.
        $street = [$shipping->getLine1()];
        if ($shipping->getLine2() !== null) {
            $street[] = $shipping->getLine2();
        }
        $quote->getShippingAddress()->addData([
            'street' => $street,
            'city' => $shipping->getCity(),
            'postcode' => $shipping->getZipcode(),
            'country_id' => $countryId,
            'region' => $regionResult->getRegionName(),
            'region_id' => $regionResult->getRegionId(),
        ]);
        return null;
    }

    /**
     * Match the state Affirm sent to one of the country's regions.
     *
     * @param ShippingAddress $shipping
     * @param string $countryId The Magento country id
     * @return RegionResolution The region (its id is null when none matched and the country does not require one),
     *                          or INVALID_SHIPPING_ADDRESS
     */
    public function resolveRegion(ShippingAddress $shipping, $countryId)
    {
        // Affirm's "state" may be a code (CA) or a name (California); Magento needs the region id, so try the code,
        // then the name. Only whitespace is trimmed: both lookups are case-insensitive through the database collation,
        // and a name is matched against Magento's default (English) region name, so a localized one is not matched.
        $state = trim((string)$shipping->getState());
        $region = $this->regionFactory->create()->loadByCode($state, $countryId);
        if (!$region->getId()) {
            $region = $this->regionFactory->create()->loadByName($state, $countryId);
        }
        if ($region->getId()) {
            return RegionResolution::found($region->getId(), $region->getName());
        }
        // No match is fine for a country without regions (the text is kept as the region name), but where Magento
        // requires one, rates and tax would be computed without a region and could differ from the order.
        if ($this->directoryHelper->isRegionRequired($countryId)) {
            return RegionResolution::failed(
                Errors::INVALID_SHIPPING_ADDRESS,
                'Unknown state for this country',
                ['shipping.state']
            );
        }
        return RegionResolution::found(null, $state);
    }

    /**
     * Affirm sends ISO 3166-1 alpha-3 country codes (USA / CAN); Magento's address country_id is alpha-2.
     * Accepts either and returns the Magento country id, or null when the country is unknown.
     *
     * @param string $code
     * @return string|null
     */
    public function resolveCountryId($code)
    {
        // Magento's country lookup throws for a code that is not 2 (ISO 3166-1 alpha-2) or 3 (alpha-3) characters long,
        // such as a country name or an empty value: that is an address Affirm sent, not a failure of ours.
        try {
            $countryId = $this->countryFactory->create()->loadByCode(trim((string)$code))->getCountryId();
        } catch (LocalizedException $e) {
            return null;
        }
        return $countryId ?: null;
    }

    /**
     * Look up the country Affirm sent and check the store ships there.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param ShippingAddress $shipping
     * @return CountryResolution The Magento country id, or UNSUPPORTED_SHIPPING_ZONE / INVALID_SHIPPING_ADDRESS
     */
    private function resolveCountry($quote, ShippingAddress $shipping)
    {
        $countryId = $this->resolveCountryId($shipping->getCountry());
        if (!$countryId) {
            return CountryResolution::failed(
                Errors::INVALID_SHIPPING_ADDRESS,
                'Unknown country',
                ['shipping.country']
            );
        }
        // Only the store-wide allowed countries are checked here. A country that a carrier excludes
        // (sallowspecific / specificcountry) is left to Magento's rate collection: that carrier returns no rate, and
        // if no carrier is left the caller gets SHIPPING_METHOD_UNAVAILABLE instead of UNSUPPORTED_SHIPPING_ZONE.
        $allowed = $quote->getStore()->getConfig('general/country/allow');
        if ($allowed !== null && !in_array($countryId, explode(',', (string)$allowed), true)) {
            return CountryResolution::failed(
                Errors::UNSUPPORTED_SHIPPING_ZONE,
                'Shipping to this country is not supported',
                ['shipping.country']
            );
        }
        return CountryResolution::found($countryId);
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @return ShippingCalculation|null Null when every item is available; otherwise the failed calculation
     */
    private function checkStock($quote)
    {
        foreach ($quote->getAllItems() as $item) {
            if ($item->getHasError()) {
                return ShippingCalculation::failed(
                    Errors::INVENTORY_UNAVAILABLE,
                    'One or more items are unavailable'
                );
            }
        }
        return null;
    }
}

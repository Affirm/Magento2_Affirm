<?php
namespace Astound\Affirm\Model\Express;

use Astound\Affirm\Gateway\Http\Client\ClientService;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;

/**
 * Express Checkout, step 4: after the shopper confirms in Affirm, read the checkout back and make the
 * Magento quote match what they chose (addresses and shipping method), then recalculate totals.
 *
 * The gateway's pre_authorize / order_authorize commands that run on submit then compare the
 * recalculated grand total with Affirm's total (in cents) before anything is authorized, so a mismatch
 * stops the order without leaving an authorized transaction behind.
 */
class CheckoutReconciler
{
    const VARIANT_EXPRESS = 'express';

    /** @var TransferFactoryInterface */
    private $transferFactory;

    /** @var ClientService */
    private $client;

    /** @var ShippingTotalsCalculator */
    private $calculator;

    /** @var AffirmLoggerInterface */
    private $logger;

    public function __construct(
        TransferFactoryInterface $transferFactory,
        ClientService $client,
        ShippingTotalsCalculator $calculator,
        AffirmLoggerInterface $logger
    ) {
        $this->transferFactory = $transferFactory;
        $this->client = $client;
        $this->calculator = $calculator;
        $this->logger = $logger;
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @param string $token
     * @param string $countryCode Affirm country code (USA / CAN)
     * @return void The quote is changed only for an Express checkout. A standard checkout is left alone: it
     *              reaches this when Express is enabled, because both come back through the same confirmation.
     * @throws LocalizedException
     */
    public function reconcile($quote, $token, $countryCode)
    {
        $checkout = $this->readCheckout($token, $countryCode);
        // Affirm marks Express checkouts as merchant.checkout_variant in the read-checkout response
        $variant = $checkout['merchant']['checkout_variant'] ?? ($checkout['checkout_variant'] ?? null);
        if ($variant !== self::VARIANT_EXPRESS) {
            return;
        }

        $shipping = $checkout['shipping'] ?? [];
        $shippingAddress = $this->addressFields($shipping);
        if (!$quote->getIsVirtual()) {
            if (!$shippingAddress) {
                throw new LocalizedException(__('Affirm did not return a shipping address for this checkout.'));
            }
            $this->applyShipping($quote, $shipping, $shippingAddress, $checkout);
        }
        $this->applyBilling($quote, $checkout['billing'] ?? [], $shipping);

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        $this->logTotals($quote, $checkout);
    }

    /**
     * Debug log of the recalculated quote next to what Affirm expects: the pre-authorize check declines the order
     * when Affirm's total (cents) is not exactly the quote's grand total.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param array $checkout The read-checkout response
     */
    private function logTotals($quote, array $checkout)
    {
        $address = $quote->getShippingAddress();
        $this->logger->debug('Affirm express reconcile totals', [
            'affirm' => [
                'total' => $checkout['total'] ?? null,
                'subtotal' => $checkout['metadata']['subtotal'] ?? null,
                'shipping_amount' => $checkout['shipping_amount'] ?? null,
                'tax_amount' => $checkout['tax_amount'] ?? null,
                'shipping_type' => $checkout['metadata']['shipping_type'] ?? null,
                'discounts' => $checkout['discounts'] ?? null,
            ],
            'quote' => [
                'grand_total' => $quote->getGrandTotal(),
                'base_grand_total' => $quote->getBaseGrandTotal(),
                'subtotal' => $quote->getSubtotal(),
                'subtotal_with_discount' => $quote->getSubtotalWithDiscount(),
                'currency' => $quote->getQuoteCurrencyCode(),
                'shipping_method' => $address->getShippingMethod(),
                'shipping_amount' => $address->getShippingAmount(),
                'shipping_discount_amount' => $address->getShippingDiscountAmount(),
                'discount_amount' => $address->getDiscountAmount(),
                'tax_amount' => $address->getTaxAmount(),
                'address_grand_total' => $address->getGrandTotal(),
            ],
            'shipping_inputs' => $this->shippingInputs($quote, $address),
        ]);
    }

    /**
     * What the carriers price on: quantities, weight and the rates offered. A debug aid, so a failure to read any of
     * it is logged as such instead of breaking the checkout.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address
     * @return array
     */
    private function shippingInputs($quote, $address)
    {
        try {
            $items = [];
            foreach ((array)$quote->getAllItems() as $item) {
                $items[] = [
                    'sku' => $item->getSku(),
                    'type' => $item->getProductType(),
                    'qty' => $item->getQty(),
                    'parent_item_id' => $item->getParentItemId(),
                    'free_shipping' => $item->getFreeShipping(),
                    'virtual' => $item->getIsVirtual(),
                ];
            }
            $rates = [];
            foreach ((array)$address->getAllShippingRates() as $rate) {
                $rates[] = [
                    'code' => $rate->getCode(),
                    'price' => $rate->getPrice(),
                    'error' => $rate->getErrorMessage(),
                ];
            }
            return [
                'quote_items_count' => $quote->getItemsCount(),
                'quote_items_qty' => $quote->getItemsQty(),
                'address_item_qty' => $address->getItemQty(),
                'address_weight' => $address->getWeight(),
                'address_free_shipping' => $address->getFreeShipping(),
                'address_free_method_weight' => $address->getFreeMethodWeight(),
                'quote_items' => $items,
                'rates' => $rates,
            ];
        } catch (\Throwable $e) {
            return ['unreadable' => $e->getMessage()];
        }
    }

    /**
     * @param string $token
     * @param string $countryCode
     * @return array
     * @throws LocalizedException
     */
    private function readCheckout($token, $countryCode)
    {
        try {
            $transfer = $this->transferFactory->create([
                'body' => '',
                'path' => $token,
                'method' => ClientService::GET,
                'country_code' => $countryCode,
            ]);
            $response = $this->client->placeRequest($transfer);
        } catch (\Exception $e) {
            throw new LocalizedException(__('We could not read your checkout from Affirm. Please try again.'), $e);
        }
        // A real read-checkout response has no checkout_id; errors carry status_code/type/code instead
        if (!is_array($response) || isset($response['status_code']) || empty($response['checkout_status'])) {
            throw new LocalizedException(__('We could not read your checkout from Affirm. Please try again.'));
        }
        return $response;
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @param array $shipping
     * @param array $addressFields
     * @param array $checkout
     * @throws LocalizedException
     */
    private function applyShipping($quote, array $shipping, array $addressFields, array $checkout)
    {
        $addressFailure = $this->calculator->applyAddress($quote, ShippingAddress::fromArray($addressFields));
        if ($addressFailure !== null) {
            throw new LocalizedException(
                __('The shipping address from Affirm cannot be used: %1', $addressFailure->getError()['message'])
            );
        }

        $address = $quote->getShippingAddress();
        // Affirm can return an empty shipping name; the billing name is the shopper's name then
        $address->addData($this->nameFields($shipping, $checkout['billing'] ?? []));
        // Affirm's Express response puts the shopper's phone under billing; use it when shipping has none
        $phone = $shipping['phone_number'] ?? ($checkout['billing']['phone_number'] ?? null);
        if (!empty($phone)) {
            $address->setData('telephone', $phone);
        }

        // Affirm returns the option the shopper chose as shipping.shipping_type: the Magento rate code
        // (<carrier>_<method>) that our shipping-totals callback sent for that option.
        $option = $checkout['shipping_option'] ?? [];
        $method = $shipping['shipping_type'] ?? ($option['shipping_type'] ?? ($checkout['shipping_type'] ?? null));
        if (!$method) {
            throw new LocalizedException(__('Affirm did not return a shipping method for this checkout.'));
        }

        // Totals first, then the rates, as the shipping-totals callback does: collecting the totals is what sets the
        // address quantity, weight and free-shipping flag the carriers price on. Rates collected before that are
        // priced on stale values (a configurable product's parent and child rows both counted), so the order total
        // would not match the one the callback offered Affirm.
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        $address->setCollectShippingRates(true);
        $address->collectShippingRates();
        if (!$address->getShippingRateByCode($method)) {
            throw new LocalizedException(__('The shipping method chosen in Affirm is no longer available.'));
        }
        $address->setData('shipping_method', $method);
    }

    /**
     * Billing falls back to the shipping address when Affirm returns none
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param array $billing
     * @param array $shipping
     */
    private function applyBilling($quote, array $billing, array $shipping)
    {
        $source = $this->addressFields($billing) ? $billing : $shipping;
        $fields = $this->addressFields($source);
        if (!$fields) {
            // Only a virtual quote gets here (a shipping address is required otherwise), and nothing else checks it
            throw new LocalizedException(__('Affirm did not return a billing address for this checkout.'));
        }
        // Affirm returns USA/CAN; Magento's quote address validator rejects anything but its own country id
        $countryId = $this->calculator->resolveCountryId($fields['country']);
        if (!$countryId) {
            throw new LocalizedException(__('The billing address from Affirm cannot be used: Unknown country'));
        }
        // The region id decides tax when it is based on the billing address, and a region-required country has to
        // have one, as for the shipping address
        $region = $this->calculator->resolveRegion(ShippingAddress::fromArray($fields), $countryId);
        if ($region->hasErrors()) {
            throw new LocalizedException(
                __('The billing address from Affirm cannot be used: %1', $region->getError()['message'])
            );
        }
        $data = $this->nameFields($billing, $shipping) + [
            'street' => array_values(array_filter([$fields['line1'], $fields['line2'] ?? null])),
            'city' => $fields['city'],
            'postcode' => $fields['zipcode'],
            'country_id' => $countryId,
            'region' => $region->getRegionName(),
            'region_id' => $region->getRegionId(),
        ];
        $email = $billing['email'] ?? ($shipping['email'] ?? null);
        if ($email) {
            $data['email'] = $email;
            $quote->setData('customer_email', $email);
        }
        $phone = $billing['phone_number'] ?? ($shipping['phone_number'] ?? null);
        if (!empty($phone)) {
            $data['telephone'] = $phone;
        }
        $quote->getBillingAddress()->addData($data);
    }

    /**
     * Affirm address object -> flat line1/line2/city/state/zipcode/country, or [] when incomplete
     *
     * @param array $contact
     * @return array
     */
    private function addressFields(array $contact)
    {
        $address = $contact['address'] ?? $contact;
        foreach (['line1', 'city', 'state', 'zipcode', 'country'] as $required) {
            if (empty($address[$required])) {
                return [];
            }
        }
        return [
            'line1' => $address['line1'],
            'line2' => $address['line2'] ?? '',
            'city' => $address['city'],
            'state' => $address['state'],
            'zipcode' => $address['zipcode'],
            'country' => $address['country'],
        ];
    }

    /**
     * @param array $contact
     * @param array $fallback Contact whose name is used when $contact has none
     * @return array
     */
    private function nameFields(array $contact, array $fallback = [])
    {
        $name = $contact['name'] ?? [];
        if (!array_filter($name) && $fallback) {
            $name = $fallback['name'] ?? [];
        }
        $first = $name['first'] ?? null;
        $last = $name['last'] ?? null;
        if ($first === null && $last === null && !empty($name['full'])) {
            $parts = explode(' ', trim($name['full']), 2);
            $first = $parts[0];
            $last = $parts[1] ?? $parts[0];
        }
        return array_filter(
            ['firstname' => $first, 'lastname' => $last],
            function ($value) {
                return $value !== null && $value !== '';
            }
        );
    }
}

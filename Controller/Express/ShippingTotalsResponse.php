<?php
namespace Astound\Affirm\Controller\Express;

/**
 * The 200 response of the Shipping & Totals callback, in the shape Affirm expects:
 * { "order_id", "currency", "subtotal", "shipping_options": [ ... ] }. Amounts are in minor units.
 */
final class ShippingTotalsResponse
{
    /** @var string */
    private $orderId;

    /** @var string */
    private $currency;

    /** @var int */
    private $subtotal;

    /** @var array */
    private $shippingOptions;

    /**
     * @param string $orderId Affirm order_id, echoed back
     * @param string $currency ISO 4217 code; returned uppercase whatever case the caller sent
     * @param int $subtotal Quote subtotal in minor units
     * @param array $shippingOptions One entry per available shipping method
     */
    public function __construct($orderId, $currency, $subtotal, array $shippingOptions)
    {
        $this->orderId = $orderId;
        $this->currency = strtoupper($currency);
        $this->subtotal = $subtotal;
        $this->shippingOptions = $shippingOptions;
    }

    /**
     * @return string
     */
    public function getOrderId()
    {
        return $this->orderId;
    }

    /**
     * @return string
     */
    public function getCurrency()
    {
        return $this->currency;
    }

    /**
     * @return int
     */
    public function getSubtotal()
    {
        return $this->subtotal;
    }

    /**
     * @return array
     */
    public function getShippingOptions()
    {
        return $this->shippingOptions;
    }

    /**
     * @return array The JSON body to send to Affirm
     */
    public function toArray()
    {
        return [
            'order_id' => $this->orderId,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'shipping_options' => $this->shippingOptions,
        ];
    }
}

<?php
namespace Astound\Affirm\Model\Express;

/**
 * Outcome of ShippingTotalsCalculator::calculate(): the shipping options with their totals and the subtotal they were
 * priced on, or one error in the shape Affirm expects ({ error_code, message, fields? }).
 */
final class ShippingCalculation
{
    /** @var array[]|null */
    private $options;

    /** @var int|null */
    private $subtotal;

    /** @var array|null */
    private $error;

    /**
     * @param array[]|null $options
     * @param int|null $subtotal
     * @param array|null $error
     */
    private function __construct($options, $subtotal, $error)
    {
        $this->options = $options;
        $this->subtotal = $subtotal;
        $this->error = $error;
    }

    /**
     * @param array[] $options One entry per available shipping method
     * @param int $subtotal Item cost after discounts, excluding tax and shipping, in minor units, for the same
     *                      address the options were priced with
     * @return self
     */
    public static function calculated(array $options, $subtotal)
    {
        return new self($options, $subtotal, null);
    }

    /**
     * @param string $code Error code constant from Errors
     * @param string $message
     * @param string[] $fields
     * @return self
     */
    public static function failed($code, $message, array $fields = [])
    {
        $error = ['error_code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        return new self(null, null, $error);
    }

    /**
     * @return bool True when the shipping options could not be calculated; getError() then says why
     */
    public function hasErrors()
    {
        return $this->error !== null;
    }

    /**
     * @return array[] shipping_options entries; empty unless calculated
     */
    public function getOptions()
    {
        return $this->options ?? [];
    }

    /**
     * @return int Subtotal in minor units; 0 unless calculated
     */
    public function getSubtotal()
    {
        return $this->subtotal ?? 0;
    }

    /**
     * @return array|null Null when calculated; otherwise { error_code, message, fields? }
     */
    public function getError()
    {
        return $this->error;
    }
}

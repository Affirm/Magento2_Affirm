<?php
namespace Astound\Affirm\Model\Express;

/**
 * Outcome of ShippingTotalsCalculator::calculate(): the shipping options with their totals, or one error in the
 * shape Affirm expects ({ error_code, message, fields? }).
 */
final class ShippingCalculation
{
    /** @var array[]|null */
    private $options;

    /** @var array|null */
    private $error;

    /**
     * @param array[]|null $options
     * @param array|null $error
     */
    private function __construct($options, $error)
    {
        $this->options = $options;
        $this->error = $error;
    }

    /**
     * @param array[] $options One entry per available shipping method
     * @return self
     */
    public static function calculated(array $options)
    {
        return new self($options, null);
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
        return new self(null, $error);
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
     * @return array|null Null when calculated; otherwise { error_code, message, fields? }
     */
    public function getError()
    {
        return $this->error;
    }
}

<?php
namespace Astound\Affirm\Model\Express;

/**
 * Outcome of ShippingTotalsCalculator's country check: the Magento country id of the country Affirm sent, or one
 * error in the shape Affirm expects ({ error_code, message, fields? }).
 */
final class CountryResolution
{
    /** @var string|null */
    private $countryId;

    /** @var array|null */
    private $error;

    /**
     * @param string|null $countryId
     * @param array|null $error
     */
    private function __construct($countryId, $error)
    {
        $this->countryId = $countryId;
        $this->error = $error;
    }

    /**
     * @param string $countryId
     * @return self
     */
    public static function found($countryId)
    {
        return new self($countryId, null);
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
     * @return bool True when the country is unknown or not shipped to; getError() then says why
     */
    public function hasErrors()
    {
        return $this->error !== null;
    }

    /**
     * @return string|null Null unless resolved
     */
    public function getCountryId()
    {
        return $this->countryId;
    }

    /**
     * @return array|null Null when resolved; otherwise { error_code, message, fields? }
     */
    public function getError()
    {
        return $this->error;
    }
}

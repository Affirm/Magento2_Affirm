<?php
namespace Astound\Affirm\Model\Express;

/**
 * Outcome of ShippingTotalsCalculator's state check: the region to put on the quote address, or one error in the
 * shape Affirm expects ({ error_code, message, fields? }).
 *
 * Where a country has no regions the state text is accepted as it is: the region id is then null and the name is
 * the text Affirm sent.
 */
final class RegionResolution
{
    /** @var int|null */
    private $regionId;

    /** @var string|null */
    private $regionName;

    /** @var array|null */
    private $error;

    /**
     * @param int|null $regionId
     * @param string|null $regionName
     * @param array|null $error
     */
    private function __construct($regionId, $regionName, $error)
    {
        $this->regionId = $regionId;
        $this->regionName = $regionName;
        $this->error = $error;
    }

    /**
     * @param int|null $regionId Null when the state did not match a region and the country does not require one
     * @param string $regionName Magento's name of the region, or the state text Affirm sent when none matched
     * @return self
     */
    public static function found($regionId, $regionName)
    {
        return new self($regionId, $regionName, null);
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
     * @return bool True when the state is unknown for a country that requires one; getError() then says why
     */
    public function hasErrors()
    {
        return $this->error !== null;
    }

    /**
     * @return int|null Null when no region matched, or on error
     */
    public function getRegionId()
    {
        return $this->regionId;
    }

    /**
     * @return string|null Null on error
     */
    public function getRegionName()
    {
        return $this->regionName;
    }

    /**
     * @return array|null Null when resolved; otherwise { error_code, message, fields? }
     */
    public function getError()
    {
        return $this->error;
    }
}

<?php
namespace Astound\Affirm\Model\Express;

/**
 * The shipping address Affirm sends with the Shipping & Totals callback, as it sent it: { line1, line2?, city, state,
 * zipcode, country }. Only built from a payload that has the required fields (see ShippingTotalsRequest), so the
 * getters never have a missing field to deal with.
 */
final class ShippingAddress
{
    /** @var string */
    private $line1;

    /** @var string|null */
    private $line2;

    /** @var string */
    private $city;

    /** @var string */
    private $state;

    /** @var string */
    private $zipcode;

    /** @var string */
    private $country;

    /**
     * @param string $line1
     * @param string|null $line2
     * @param string $city
     * @param string $state
     * @param string $zipcode
     * @param string $country
     */
    public function __construct($line1, $line2, $city, $state, $zipcode, $country)
    {
        $this->line1 = $line1;
        $this->line2 = $line2;
        $this->city = $city;
        $this->state = $state;
        $this->zipcode = $zipcode;
        $this->country = $country;
    }

    /**
     * @param array $address { line1, line2?, city, state, zipcode, country }; the required fields are present
     * @return self
     */
    public static function fromArray(array $address)
    {
        $line2 = $address['line2'] ?? null;
        return new self(
            $address['line1'],
            is_string($line2) && trim($line2) !== '' ? $line2 : null,
            $address['city'],
            $address['state'],
            $address['zipcode'],
            $address['country']
        );
    }

    /**
     * @return string
     */
    public function getLine1()
    {
        return $this->line1;
    }

    /**
     * @return string|null Null when Affirm sent no second line
     */
    public function getLine2()
    {
        return $this->line2;
    }

    /**
     * @return string
     */
    public function getCity()
    {
        return $this->city;
    }

    /**
     * @return string A region code or name, as sent
     */
    public function getState()
    {
        return $this->state;
    }

    /**
     * @return string
     */
    public function getZipcode()
    {
        return $this->zipcode;
    }

    /**
     * @return string A country code (ISO 3166-1 alpha-3 as Affirm sends it, alpha-2 accepted), as sent
     */
    public function getCountry()
    {
        return $this->country;
    }
}

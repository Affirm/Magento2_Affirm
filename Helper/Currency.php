<?php
namespace Astound\Affirm\Helper;

/**
 * Currency amount helpers.
 */
class Currency
{
    /** Currencies without a minor unit. */
    const ZERO_DECIMAL_CURRENCIES = [
        'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    /**
     * Convert an amount to the currency's minor unit (cents for USD, the whole unit for JPY).
     *
     * @param float|string|null $amount
     * @param string $currency ISO 4217, any case
     * @return int
     */
    public function toMinorUnits($amount, $currency)
    {
        $factor = in_array(strtoupper((string)$currency), self::ZERO_DECIMAL_CURRENCIES, true) ? 1 : 100;
        return (int)round((float)$amount * $factor);
    }
}

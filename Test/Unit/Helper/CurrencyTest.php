<?php
namespace Astound\Affirm\Test\Unit\Helper;

use Astound\Affirm\Helper\Currency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurrencyTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testToMinorUnits($amount, string $currency, int $expected)
    {
        $this->assertSame($expected, (new Currency())->toMinorUnits($amount, $currency));
    }

    public static function amounts(): array
    {
        return [
            'float usd' => [10.99, 'USD', 1099],
            'numeric string, lowercase currency' => ['19.99', 'usd', 1999],
            'null is zero' => [null, 'USD', 0],
            'zero decimal currency keeps the whole unit' => [1500, 'JPY', 1500],
            'zero decimal currency, lowercase' => [1500, 'jpy', 1500],
            'rounds half up to the cent' => [0.005, 'USD', 1],
            'float noise does not lose a cent' => [19.99, 'USD', 1999],
            'negative amount' => [-5.5, 'USD', -550],
            'unknown currency defaults to cents' => [2.5, 'XYZ', 250],
        ];
    }

    public function testEveryZeroDecimalCurrencyIsAnUppercaseCode()
    {
        foreach (Currency::ZERO_DECIMAL_CURRENCIES as $code) {
            $this->assertSame(strtoupper($code), $code);
            $this->assertSame(3, strlen($code));
        }
    }
}

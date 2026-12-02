<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\StoreCurrencyValidator;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class StoreCurrencyValidatorTest extends TestCase
{
    private function validator(array $allowedCurrencies = ['USD', 'CAD']): StoreCurrencyValidator
    {
        $store = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getAvailableCurrencyCodes'])
            ->getMock();
        $store->method('getAvailableCurrencyCodes')->with(true)->willReturn($allowedCurrencies);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new StoreCurrencyValidator($storeManager);
    }

    public function testCurrencyTheStoreAcceptsPasses()
    {
        $this->assertNull($this->validator()->validate('CAD'));
    }

    public function testCurrencyIsMatchedCaseInsensitively()
    {
        $this->assertNull($this->validator()->validate('usd'));
    }

    public function testCurrencyTheStoreDoesNotAcceptReturnsCurrencyMismatch()
    {
        $this->assertSame(
            [
                'error_code' => Errors::CURRENCY_MISMATCH,
                'message' => 'Currency is not supported by this store',
                'fields' => ['currency'],
            ],
            $this->validator(['USD'])->validate('EUR')
        );
    }

    public function testStoreWithNoAcceptedCurrencyRejectsEverything()
    {
        $error = $this->validator([])->validate('USD');

        $this->assertSame(Errors::CURRENCY_MISMATCH, $error['error_code']);
    }

    public function testItNeverThrows()
    {
        $this->assertIsArray($this->validator(['USD'])->validate(''));
    }
}

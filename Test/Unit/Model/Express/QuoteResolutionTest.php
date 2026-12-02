<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\QuoteResolution;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class QuoteResolutionTest extends TestCase
{
    public function testFoundCarriesTheQuoteAndNoError()
    {
        $quote = new DataObject(['store_id' => 1]);

        $resolution = QuoteResolution::found($quote);

        $this->assertTrue($resolution->isResolved());
        $this->assertSame($quote, $resolution->getQuote());
        $this->assertNull($resolution->getError());
    }

    public function testFailedCarriesTheErrorAndNoQuote()
    {
        $resolution = QuoteResolution::failed(
            Errors::CURRENCY_MISMATCH,
            'Currency does not match the order',
            ['currency']
        );

        $this->assertFalse($resolution->isResolved());
        $this->assertNull($resolution->getQuote());
        $this->assertSame(
            [
                'error_code' => Errors::CURRENCY_MISMATCH,
                'message' => 'Currency does not match the order',
                'fields' => ['currency'],
            ],
            $resolution->getError()
        );
    }

    public function testFailedWithoutFieldsOmitsTheFieldsKey()
    {
        $resolution = QuoteResolution::failed(Errors::ORDER_NOT_FOUND, 'No active order found for order_id');

        $this->assertSame(
            ['error_code' => Errors::ORDER_NOT_FOUND, 'message' => 'No active order found for order_id'],
            $resolution->getError()
        );
    }
}

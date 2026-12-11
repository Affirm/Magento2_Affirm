<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Model\Checkout;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\TestCase;

class CheckoutInitTokenTest extends TestCase
{
    /**
     * @param string|null $method The payment method already on the quote
     */
    private function initToken(?string $method): Payment
    {
        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getQuote', 'save'])
            ->getMock();
        if ($method !== null) {
            $payment->setData('method', $method);
        }
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($payment);
        $quote->method('getCurrency')->willReturn(new \Magento\Framework\DataObject(['quote_currency_code' => 'USD']));
        $payment->method('getQuote')->willReturn($quote);

        // Only the quote is used, so the many collaborators of the constructor are not needed
        $checkout = (new \ReflectionClass(Checkout::class))->newInstanceWithoutConstructor();
        $checkout->quote = $quote;
        $checkout->initToken('tok_123');

        return $payment;
    }

    public function testAffirmReplacesAPaymentMethodLeftOnTheQuote(): void
    {
        $this->assertSame('affirm_gateway', $this->initToken('checkmo')->getMethod());
    }

    public function testAffirmIsSetWhenTheQuoteHasNoMethod(): void
    {
        $this->assertSame('affirm_gateway', $this->initToken(null)->getMethod());
    }

    public function testTheTokenAndCountryAreKeptOnThePayment(): void
    {
        $payment = $this->initToken('checkmo');

        $this->assertSame('tok_123', $payment->getAdditionalInformation('checkout_token'));
        $this->assertSame('USA', $payment->getAdditionalInformation('country_code'));
    }
}

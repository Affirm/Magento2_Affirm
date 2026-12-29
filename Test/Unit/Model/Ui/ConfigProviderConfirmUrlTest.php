<?php
namespace Astound\Affirm\Test\Unit\Model\Ui;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config as ConfigAffirm;
use Astound\Affirm\Model\Payment\ConfirmUrlSignature;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\UrlInterface;
use Magento\Payment\Gateway\ConfigInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

/**
 * The confirm URL carries the quote and its signature, so a confirmation that arrives without the session cookie
 * can still find the quote.
 */
class ConfigProviderConfirmUrlTest extends TestCase
{
    private function quote($id, $customerId = null): Quote
    {
        // getCustomerId() is a magic accessor over the quote's data, so it cannot be configured on a mock
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $quote->method('getId')->willReturn($id);
        $quote->setData('customer_id', $customerId);
        return $quote;
    }

    private function provider(
        $sessionQuoteId,
        bool $signKey = true,
        $sessionCustomerId = null,
        string $flow = 'redirect'
    ): ConfigProvider {
        $affirmConfig = $this->createMock(ConfigAffirm::class);
        $affirmConfig->method('getCheckoutFlowType')->willReturn($flow);
        $session = $this->createMock(CheckoutSession::class);
        $session->method('getQuoteId')->willReturn($sessionQuoteId);
        $session->method('getQuote')->willReturn($this->quote($sessionQuoteId, $sessionCustomerId));
        $signature = $this->createMock(ConfirmUrlSignature::class);
        $signature->method('getParams')->willReturnCallback(
            fn($id) => $signKey ? ['quote_id' => (string)$id, 'quote_exp' => '1', 'quote_sig' => 'sig-' . $id] : []
        );

        return new ConfigProvider(
            $this->createMock(ConfigInterface::class),
            $this->createMock(UrlInterface::class),
            $session,
            $this->createMock(ProductMetadataInterface::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $signature
        );
    }

    public function testTheSessionsQuoteIsNamedAndSigned(): void
    {
        $this->assertSame(
            ['_secure' => true, '_query' => ['quote_id' => '42', 'quote_exp' => '1', 'quote_sig' => 'sig-42']],
            $this->provider(42)->getConfirmUrlParams()
        );
    }

    public function testAGivenQuoteIsUsedInsteadOfTheSessionsOne(): void
    {
        $params = $this->provider(42)->getConfirmUrlParams($this->quote(77));

        $this->assertSame('77', $params['_query']['quote_id']);
        $this->assertSame('sig-77', $params['_query']['quote_sig']);
    }

    public function testWithoutAKeyToSignWithTheUrlIsThePlainOne(): void
    {
        $this->assertSame(['_secure' => true], $this->provider(42, false)->getConfirmUrlParams());
    }

    public function testWithoutAQuoteTheUrlIsThePlainOne(): void
    {
        $this->assertSame(['_secure' => true], $this->provider(null)->getConfirmUrlParams());
    }

    public function testACustomersQuoteIsNotSignedBecauseRecoveryRefusesIt(): void
    {
        $this->assertSame(['_secure' => true], $this->provider(42, true, 9)->getConfirmUrlParams());
        $this->assertSame(
            ['_secure' => true],
            $this->provider(42)->getConfirmUrlParams($this->quote(77, 9))
        );
    }

    public function testModalModeUsesThePlainUrlBecauseItsReturnIsNotCrossSite(): void
    {
        $this->assertSame(['_secure' => true], $this->provider(42, true, null, 'modal')->getConfirmUrlParams());
    }
}

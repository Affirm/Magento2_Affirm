<?php
namespace Astound\Affirm\Test\Unit\Model\Ui;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config as ConfigAffirm;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\UrlInterface;
use Magento\Payment\Gateway\ConfigInterface;
use PHPUnit\Framework\TestCase;

/**
 * The confirm URL carries the quote and its signature, so a confirmation that arrives without the session cookie
 * can still find the quote.
 */
class ConfigProviderConfirmUrlTest extends TestCase
{
    private function provider($sessionQuoteId): ConfigProvider
    {
        $session = $this->createMock(CheckoutSession::class);
        $session->method('getQuoteId')->willReturn($sessionQuoteId);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(fn($data) => 'sig-' . $data);

        return new ConfigProvider(
            $this->createMock(ConfigInterface::class),
            $this->createMock(UrlInterface::class),
            $session,
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ConfigAffirm::class),
            $this->createMock(Logger::class),
            $encryptor
        );
    }

    public function testTheSessionsQuoteIsNamedAndSigned(): void
    {
        $this->assertSame(
            ['_secure' => true, '_query' => ['quote_id' => 42, 'quote_sig' => 'sig-42']],
            $this->provider(42)->getConfirmUrlParams()
        );
    }

    public function testAGivenQuoteIsUsedInsteadOfTheSessionsOne(): void
    {
        $params = $this->provider(42)->getConfirmUrlParams(77);

        $this->assertSame(77, $params['_query']['quote_id']);
        $this->assertSame('sig-77', $params['_query']['quote_sig']);
    }

    public function testWithoutAQuoteTheUrlIsThePlainOne(): void
    {
        $this->assertSame(['_secure' => true], $this->provider(null)->getConfirmUrlParams());
    }
}

<?php
namespace Astound\Affirm\Test\Unit\Model\Express\PDP;

use Astound\Affirm\Model\Express\PDP\ProductQuoteSigner;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;

class ProductQuoteSignerTest extends TestCase
{
    private function signer(?EncryptorInterface $encryptor = null): ProductQuoteSigner
    {
        return new ProductQuoteSigner($encryptor ?: $this->createMock(EncryptorInterface::class));
    }

    public function testSignsTheQuoteIdAsAString(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->once())->method('hash')->with('42')->willReturn('signed');

        $this->assertSame('signed', $this->signer($encryptor)->sign(42));
    }

    public function testAcceptsWhatTheEncryptorValidates(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('validateHash')->willReturnCallback(fn($id, $sig) => $id === '42' && $sig === 'good');
        $signer = $this->signer($encryptor);

        $this->assertTrue($signer->isValid('42', 'good'));
        $this->assertFalse($signer->isValid('43', 'good'));
        $this->assertFalse($signer->isValid('42', 'forged'));
    }

    public function testRejectsMissingOrMalformedValuesWithoutAskingTheEncryptor(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->never())->method('validateHash');
        $signer = $this->signer($encryptor);

        $this->assertFalse($signer->isValid(null, 'sig'));
        $this->assertFalse($signer->isValid('0', 'sig'));
        $this->assertFalse($signer->isValid('abc', 'sig'));
        $this->assertFalse($signer->isValid('42', null));
        $this->assertFalse($signer->isValid('42', ''));
        $this->assertFalse($signer->isValid('42', ['sig']));
    }
}

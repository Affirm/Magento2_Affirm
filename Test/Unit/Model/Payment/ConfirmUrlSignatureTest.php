<?php
namespace Astound\Affirm\Test\Unit\Model\Payment;

use Astound\Affirm\Model\Payment\ConfirmUrlSignature;
use Magento\Framework\App\DeploymentConfig;
use PHPUnit\Framework\TestCase;

class ConfirmUrlSignatureTest extends TestCase
{
    private const NOW = 1700000000;

    private function signature(string $key = 'crypt-key'): ConfirmUrlSignature
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->with('crypt/key')->willReturn($key);
        return new ConfirmUrlSignature($deploymentConfig);
    }

    private function isValid(ConfirmUrlSignature $s, array $p, int $now = self::NOW): bool
    {
        return $s->isValid($p['quote_id'] ?? null, $p['quote_exp'] ?? null, $p['quote_sig'] ?? null, $now);
    }

    public function testItsOwnParamsAreValidUntilTheyExpire(): void
    {
        $s = $this->signature();
        $params = $s->getParams(42, self::NOW);

        $this->assertSame('42', $params['quote_id']);
        $this->assertSame((string)(self::NOW + ConfirmUrlSignature::LIFETIME), $params['quote_exp']);
        $this->assertTrue($this->isValid($s, $params));
        $this->assertTrue($this->isValid($s, $params, self::NOW + ConfirmUrlSignature::LIFETIME));
        $this->assertFalse($this->isValid($s, $params, self::NOW + ConfirmUrlSignature::LIFETIME + 1));
    }

    public function testAnotherQuoteOrAnotherExpiryNeedsAnotherSignature(): void
    {
        $s = $this->signature();
        $params = $s->getParams(42, self::NOW);

        $this->assertFalse($this->isValid($s, ['quote_id' => '43'] + $params));
        $this->assertFalse($this->isValid($s, ['quote_exp' => (string)(self::NOW + 999999)] + $params));
    }

    public function testASignatureOfAnotherKeyIsNotValid(): void
    {
        $params = $this->signature('other-key')->getParams(42, self::NOW);

        $this->assertFalse($this->isValid($this->signature(), $params));
    }

    public function testAPasswordHashStyleSignatureAnyoneCanMakeIsNotValid(): void
    {
        $s = $this->signature();
        // What Encryptor::validateHash() would accept: "hash:salt:version", all chosen by the caller
        $forged = hash('sha256', 'salt42') . ':salt:1';
        $params = ['quote_id' => '42', 'quote_exp' => (string)(self::NOW + 60), 'quote_sig' => $forged];

        $this->assertFalse($this->isValid($s, $params));
        // And the plain hash of the id and expiry, which needs no key either
        $plain = hash('sha256', '42.' . $params['quote_exp']);
        $this->assertFalse($this->isValid($s, ['quote_sig' => $plain] + $params));
    }

    public function testMissingOrMalformedParamsAreNotValid(): void
    {
        $s = $this->signature();
        $params = $s->getParams(42, self::NOW);

        $this->assertFalse($this->isValid($s, []));
        $this->assertFalse($this->isValid($s, ['quote_id' => '42x'] + $params));
        $this->assertFalse($this->isValid($s, ['quote_exp' => 'abc'] + $params));
        $this->assertFalse($s->isValid('42', $params['quote_exp'], ['x'], self::NOW));
        $this->assertFalse($this->isValid($s, ['quote_sig' => ''] + $params));
    }

    public function testWithoutAKeyNothingIsSignedOrValid(): void
    {
        $s = $this->signature('');

        $this->assertSame([], $s->getParams(42, self::NOW));
        $this->assertFalse($s->isValid('42', (string)(self::NOW + 60), hash_hmac('sha256', '42.' . (self::NOW + 60), ''), self::NOW));
    }

    public function testAQuoteIdThatIsNotANumberIsNotSigned(): void
    {
        $this->assertSame([], $this->signature()->getParams('4 2', self::NOW));
    }
}

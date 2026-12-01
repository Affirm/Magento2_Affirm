<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\AffirmSignatureValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AffirmSignatureValidatorTest extends TestCase
{
    private const KEY = 'private-key';
    private const BODY = '{"order_id":"abc","currency":"USD"}';
    private const NOW = 1700000000;

    private function hash(string $body = self::BODY, string $key = self::KEY, int $t = self::NOW): string
    {
        return hash_hmac('sha512', $t . '.' . $body, $key);
    }

    /** Affirm's real format: t=<ts>,v0=<hash made with the older key>[=<hash made with the newer key>] */
    private function header(string $body = self::BODY, string $key = self::KEY, int $t = self::NOW): string
    {
        return 't=' . $t . ',v0=' . $this->hash($body, $key, $t);
    }

    private function assertRejected(
        string $header,
        string $body = self::BODY,
        string $key = self::KEY,
        ?string $reason = null
    ): void {
        $result = (new AffirmSignatureValidator())->validateRequest($header, $body, $key, self::NOW);
        $this->assertFalse($result->isValid());
        if ($reason !== null) {
            $this->assertSame($reason, $result->getReason());
        }
    }

    private function assertAccepted(string $header): void
    {
        $result = (new AffirmSignatureValidator())->validateRequest($header, self::BODY, self::KEY, self::NOW);
        $this->assertTrue($result->isValid());
        $this->assertNull($result->getReason());
    }

    public function testValidSignaturePasses()
    {
        $this->assertAccepted($this->header());
    }

    public function testHeaderWithOnlyTheNewerKeyMatchingPasses()
    {
        $header = 't=' . self::NOW . ',v0=' . $this->hash(self::BODY, 'rotated-out-key') . '=' . $this->hash();
        $this->assertAccepted($header);
    }

    public function testHeaderWithOnlyTheOlderKeyMatchingPasses()
    {
        $header = 't=' . self::NOW . ',v0=' . $this->hash() . '=' . $this->hash(self::BODY, 'brand-new-key');
        $this->assertAccepted($header);
    }

    public function testHeaderWhereNeitherKeyMatchesIsRejected()
    {
        $header = 't=' . self::NOW . ',v0=' . $this->hash(self::BODY, 'key-a') . '=' . $this->hash(self::BODY, 'key-b');
        $this->assertRejected($header);
    }

    public function testV1NameWithASingleHashIsStillAccepted()
    {
        $header = 't=' . self::NOW . ',v1=' . $this->hash();
        $this->assertAccepted($header);
    }

    public function testUppercaseHexIsAccepted()
    {
        $header = 't=' . self::NOW . ',v0=' . strtoupper($this->hash());
        $this->assertAccepted($header);
    }

    public function testHeaderWithEmptyHashIsRejectedAsMalformed()
    {
        $this->assertRejected('t=' . self::NOW . ',v0=', self::BODY, self::KEY, Errors::SIGNATURE_MALFORMED);
    }

    public function testHeaderWithoutAnyHashFieldIsRejectedAsMalformed()
    {
        $this->assertRejected('t=' . self::NOW, self::BODY, self::KEY, Errors::SIGNATURE_MALFORMED);
    }

    public function testTamperedBodyRejected()
    {
        $this->assertRejected($this->header(), self::BODY . ' ', self::KEY, Errors::SIGNATURE_MISMATCH);
    }

    public function testHeaderCarryingBothV0AndV1AcceptsWhenV0Matches()
    {
        $header = 't=' . self::NOW . ',v0=' . $this->hash() . ',v1=' . $this->hash(self::BODY, 'other-key');
        $this->assertAccepted($header);
    }

    public function testHeaderCarryingBothV0AndV1AcceptsWhenOnlyV1Matches()
    {
        $header = 't=' . self::NOW . ',v0=' . $this->hash(self::BODY, 'rotated-out-key') . ',v1=' . $this->hash();
        $this->assertAccepted($header);
    }

    public function testEmptyV0DoesNotHideAMatchingV1()
    {
        $header = 't=' . self::NOW . ',v0=,v1=' . $this->hash();
        $this->assertAccepted($header);
    }

    public function testHeaderCarryingBothV0AndV1RejectsWhenNeitherMatches()
    {
        $header = 't=' . self::NOW . ',v0=' . $this->hash(self::BODY, 'key-a') . ',v1=' . $this->hash(self::BODY, 'key-b');
        $this->assertRejected($header, self::BODY, self::KEY, Errors::SIGNATURE_MISMATCH);
    }

    #[DataProvider('unusableTimestamps')]
    public function testNonNumericOrNegativeTimestampIsRejectedAsMalformed(string $timestamp)
    {
        $header = 't=' . $timestamp . ',v0=' . $this->hash();
        $this->assertRejected($header, self::BODY, self::KEY, Errors::SIGNATURE_MALFORMED);
    }

    public static function unusableTimestamps(): array
    {
        return [
            'letters' => ['abc'],
            'negative' => ['-1700000000'],
            'decimal' => ['1700000000.5'],
            'empty' => [''],
            'contains a space' => ['1700 000000'],
        ];
    }

    public function testTimestampExactlyAtThePastToleranceIsAccepted()
    {
        $this->assertAccepted($this->header(self::BODY, self::KEY, self::NOW - AffirmSignatureValidator::TOLERANCE_SECONDS));
    }

    public function testTimestampOneSecondPastTheToleranceInThePastIsRejected()
    {
        $t = self::NOW - AffirmSignatureValidator::TOLERANCE_SECONDS - 1;
        $this->assertRejected($this->header(self::BODY, self::KEY, $t), self::BODY, self::KEY, Errors::TIMESTAMP_OUT_OF_RANGE);
    }

    public function testFutureTimestampExactlyAtTheToleranceIsAccepted()
    {
        $this->assertAccepted($this->header(self::BODY, self::KEY, self::NOW + AffirmSignatureValidator::TOLERANCE_SECONDS));
    }

    public function testFutureTimestampOneSecondPastTheToleranceIsRejected()
    {
        $t = self::NOW + AffirmSignatureValidator::TOLERANCE_SECONDS + 1;
        $this->assertRejected($this->header(self::BODY, self::KEY, $t), self::BODY, self::KEY, Errors::TIMESTAMP_OUT_OF_RANGE);
    }

    public function testMissingKeyIsReportedBeforeAMalformedHeader()
    {
        $this->assertRejected('garbage', self::BODY, '', Errors::API_KEY_NOT_CONFIGURED);
    }

    public function testMissingHeaderIsReportedBeforeAMissingKey()
    {
        $this->assertRejected('', self::BODY, '', Errors::SIGNATURE_MISSING);
    }

    public function testWrongKeyRejected()
    {
        $this->assertRejected($this->header(self::BODY, 'other-key'), self::BODY, self::KEY, Errors::SIGNATURE_MISMATCH);
    }

    public function testMissingHeaderRejected()
    {
        $this->assertRejected('', self::BODY, self::KEY, Errors::SIGNATURE_MISSING);
    }

    public function testMalformedHeaderRejected()
    {
        $this->assertRejected('garbage', self::BODY, self::KEY, Errors::SIGNATURE_MALFORMED);
    }

    public function testRejectionReasonNamesTheProblemWithoutLeakingSecrets()
    {
        $header = $this->header(self::BODY, 'other-key');
        $result = (new AffirmSignatureValidator())->validateRequest($header, self::BODY, self::KEY, self::NOW);

        $this->assertSame(Errors::SIGNATURE_MISMATCH, $result->getReason());
        $this->assertStringContainsString('Signature does not match', $result->getDetail());
        $this->assertStringNotContainsString(self::KEY, $result->getDetail());
        $this->assertStringNotContainsString($this->hash(self::BODY, 'other-key'), $result->getDetail());
    }

    public function testStaleTimestampRejected()
    {
        $this->assertRejected($this->header(self::BODY, self::KEY, self::NOW - 301), self::BODY, self::KEY, Errors::TIMESTAMP_OUT_OF_RANGE);
    }

    public function testStaleTimestampIsReportedBeforeTheSignatureIsChecked()
    {
        $header = 't=' . (self::NOW - 301) . ',v0=' . $this->hash(self::BODY, 'other-key', self::NOW - 301);
        $this->assertRejected($header, self::BODY, self::KEY, Errors::TIMESTAMP_OUT_OF_RANGE);
    }

    public function testEmptyKeyRejected()
    {
        $this->assertRejected($this->header(), self::BODY, '', Errors::API_KEY_NOT_CONFIGURED);
    }
}

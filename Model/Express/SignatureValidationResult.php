<?php
namespace Astound\Affirm\Model\Express;

/**
 * Outcome of AffirmSignatureValidator::validateRequest(): valid, or invalid with a reason code (one of the
 * Errors::SIGNATURE_* / API_KEY_* / TIMESTAMP_* constants). The detail is for the module log only and never contains the key,
 * the signature or the body.
 */
final class SignatureValidationResult
{
    /** @var string|null */
    private $reason;

    /** @var string */
    private $detail;

    private function __construct($reason, $detail)
    {
        $this->reason = $reason;
        $this->detail = $detail;
    }

    /**
     * @return self
     */
    public static function valid()
    {
        return new self(null, '');
    }

    /**
     * @param string $reason Reason code constant from Errors
     * @param string $detail
     * @return self
     */
    public static function invalid($reason, $detail = '')
    {
        return new self($reason, $detail);
    }

    /**
     * @return bool
     */
    public function isValid()
    {
        return $this->reason === null;
    }

    /**
     * @return string|null Reason code, null when valid
     */
    public function getReason()
    {
        return $this->reason;
    }

    /**
     * @return string
     */
    public function getDetail()
    {
        return $this->detail;
    }
}

<?php
namespace Astound\Affirm\Model\Express;

/**
 * The fields of an X-Affirm-Signature header: "t=<unix timestamp>,v0=<hash>[=<hash>]" (or v1=).
 * Missing parts come back empty; AffirmSignatureValidator decides whether that is acceptable.
 */
final class AffirmSignatureHeader
{
    /** @var string */
    private $timestamp;

    /** @var string[] */
    private $signatures;

    /** @var bool */
    private $valid;

    /**
     * @param string $timestamp
     * @param string[] $signatures Candidate hashes (one per active key)
     * @param bool $valid Whether the header is well formed (digit timestamp and at least one signature)
     */
    public function __construct($timestamp, array $signatures, $valid)
    {
        $this->timestamp = $timestamp;
        $this->signatures = $signatures;
        $this->valid = (bool)$valid;
    }

    /**
     * @return bool
     */
    public function isValid()
    {
        return $this->valid;
    }

    /**
     * @return string Unix timestamp as sent, '' if absent
     */
    public function getTimestamp()
    {
        return $this->timestamp;
    }

    /**
     * @return string[]
     */
    public function getSignatures()
    {
        return $this->signatures;
    }
}

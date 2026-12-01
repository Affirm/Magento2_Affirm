<?php
namespace Astound\Affirm\Model\Express;

/**
 * Validates the X-Affirm-Signature header of Express Checkout callbacks.
 *
 * Format (from Affirm's sender, pba shipping_options utils.generate_signature_header; Affirm's public docs do
 * not spell it out):
 *
 *   t=<unix timestamp>,v0=<hex HMAC-SHA512 made with the older key>[=<hex HMAC-SHA512 made with the newer key>]
 *
 * Each HMAC is computed over "<timestamp>.<raw request body>" with a Private API Key of the merchant. The second
 * hash only exists while the merchant has two active keys (key rotation), so the request is valid when the
 * configured key produces either hash. "v1=" is accepted as the name of a single hash as well. All of the format
 * knowledge lives in this class.
 */
class AffirmSignatureValidator
{
    const HEADER = 'X-Affirm-Signature';

    /** Maximum allowed clock skew / age of a signed request, in seconds (replay protection). */
    const TOLERANCE_SECONDS = 300;

    /**
     * @param string $header Raw header value ('' if missing)
     * @param string $rawBody Exact request body bytes as received
     * @param string $privateKey Merchant Private API Key
     * @param int|null $now Current unix time (injectable for tests)
     * @return SignatureValidationResult
     */
    public function validateRequest($header, $rawBody, $privateKey, $now = null)
    {
        $now = $now ?? time();
        $failure = $this->validateParameters($header, $privateKey);
        if ($failure !== null) {
            return $failure;
        }

        $parsed = $this->parseHeader($header);
        if (!$parsed->isValid()) {
            return SignatureValidationResult::invalid(
                Errors::SIGNATURE_MALFORMED,
                'Signature header is malformed (expected t=<timestamp>,v0=<hash>)'
            );
        }
        $timestamp = $parsed->getTimestamp();
        $signatures = $parsed->getSignatures();

        // Cheap check first: no HMAC work for stale or replayed requests
        if (!$this->isTimestampFresh($timestamp, $now)) {
            return SignatureValidationResult::invalid(
                Errors::TIMESTAMP_OUT_OF_RANGE,
                sprintf('Timestamp out of range (%ds from server time)', $now - (int)$timestamp)
            );
        }

        return $this->validateSignatures($signatures, $timestamp, $rawBody, (string)$privateKey);
    }

    /**
     * Valid when the HMAC of "<timestamp>.<raw body>" made with the private key equals any of the header's hashes
     * (a second hash is only present while the merchant has two active keys).
     *
     * @param string[] $signatures Hex hashes from the header
     * @param string $timestamp Unix timestamp from the header (digits only)
     * @param string $rawBody Exact request body bytes as received
     * @param string $privateKey Merchant Private API Key
     * @return SignatureValidationResult
     */
    private function validateSignatures(array $signatures, $timestamp, $rawBody, $privateKey)
    {
        $expectedSignature = hash_hmac('sha512', $timestamp . '.' . $rawBody, $privateKey);
        foreach ($signatures as $signature) {
            if (hash_equals($expectedSignature, strtolower($signature))) {
                return SignatureValidationResult::valid();
            }
        }
        return SignatureValidationResult::invalid(
            Errors::SIGNATURE_MISMATCH,
            sprintf(
                'Signature does not match the configured private key (%d hash(es) in header, %d byte body)',
                count($signatures),
                strlen((string)$rawBody)
            )
        );
    }

    /**
     * @param string $timestamp Unix timestamp from the signature header (digits only)
     * @param int $now Current unix time
     * @return bool
     */
    private function isTimestampFresh($timestamp, $now)
    {
        return abs($now - (int)$timestamp) <= self::TOLERANCE_SECONDS;
    }

    /**
     * Split "t=<ts>,v0=<hash>[=<hash>]" into its fields. Hashes are collected from both the v0 and the v1 field, so a
     * header carrying a hash in either (or both) is read in full. The result is valid only when the timestamp is
     * all digits and at least one signature is present; missing parts come back empty.
     *
     * @param string $header
     * @return AffirmSignatureHeader
     */
    private function parseHeader($header)
    {
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            $kv = explode('=', trim($piece), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        $timestamp = $parts['t'] ?? '';
        $signatures = [];
        foreach (['v0', 'v1'] as $name) {
            $signatures = array_merge($signatures, explode('=', $parts[$name] ?? ''));
        }
        $signatures = array_values(array_filter($signatures, 'strlen'));
        $isValid = ctype_digit($timestamp) && $signatures;
        return new AffirmSignatureHeader($timestamp, $signatures, $isValid);
    }

    /**
     * @param string|null $header
     * @param string $privateKey
     * @return SignatureValidationResult|null The rejection, or null when both inputs are present
     */
    private function validateParameters($header, $privateKey)
    {
        if ($header === '' || $header === null) {
            return SignatureValidationResult::invalid(Errors::SIGNATURE_MISSING, 'Signature header is missing');
        }
        if ((string)$privateKey === '') {
            return SignatureValidationResult::invalid(
                Errors::API_KEY_NOT_CONFIGURED,
                'Private API key is not configured for the current mode'
            );
        }
        return null;
    }
}

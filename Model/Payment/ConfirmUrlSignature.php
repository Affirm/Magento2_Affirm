<?php

namespace Astound\Affirm\Model\Payment;

use Magento\Framework\App\DeploymentConfig;

/**
 * Names a quote in the confirm URL and signs it. Affirm's confirmation POST is cross-site, so the browser may not
 * send the session cookie back; the signed URL is what lets the confirm action find the shopper's quote.
 *
 * The signature is an HMAC with the store's crypt key over the quote id and an expiry, compared with hash_equals().
 * It is not Encryptor::validateHash(): that treats the signature as a password hash that carries its own salt and
 * algorithm, so anyone could write one that passes for any quote id.
 */
class ConfirmUrlSignature
{
    /** Seconds a confirm URL can be used to recover its quote: one trip through Affirm, not a day */
    public const LIFETIME = 3600;

    /** @var DeploymentConfig */
    private $deploymentConfig;

    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(DeploymentConfig $deploymentConfig)
    {
        $this->deploymentConfig = $deploymentConfig;
    }

    /**
     * The query parameters of the confirm URL for a quote
     *
     * @param int|string $quoteId
     * @param int|null $now Unix time; the current one when not given
     * @return array Empty when there is no key to sign with
     */
    public function getParams($quoteId, $now = null)
    {
        $key = $this->getKey();
        if ($key === '' || !$this->isDigits($quoteId)) {
            return [];
        }
        $expires = ($now ?? time()) + self::LIFETIME;

        return [
            'quote_id' => (string)$quoteId,
            'quote_exp' => (string)$expires,
            'quote_sig' => $this->sign((string)$quoteId, (string)$expires, $key)
        ];
    }

    /**
     * Whether the parameters of a confirm URL were made by getParams() and have not expired
     *
     * @param mixed $quoteId
     * @param mixed $expires
     * @param mixed $signature
     * @param int|null $now Unix time; the current one when not given
     * @return bool
     */
    public function isValid($quoteId, $expires, $signature, $now = null)
    {
        $key = $this->getKey();
        if ($key === '' || !$this->isDigits($quoteId) || !$this->isDigits($expires) || !is_string($signature)) {
            return false;
        }
        if ((int)$expires < ($now ?? time())) {
            return false;
        }

        return hash_equals($this->sign((string)$quoteId, (string)$expires, $key), $signature);
    }

    /**
     * @param string $quoteId
     * @param string $expires
     * @param string $key
     * @return string
     */
    private function sign($quoteId, $expires, $key)
    {
        return hash_hmac('sha256', $quoteId . '.' . $expires, $key);
    }

    /**
     * @return string
     */
    private function getKey()
    {
        return (string)$this->deploymentConfig->get('crypt/key');
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private function isDigits($value)
    {
        return (is_string($value) || is_int($value)) && ctype_digit((string)$value);
    }
}

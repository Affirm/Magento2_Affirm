<?php
namespace Astound\Affirm\Model\Express\PDP;

use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Signs the id of a product page express quote that goes in the confirmation URL. Affirm's cross-site POST to the
 * confirmation URL may arrive without the shopper's session, and the quote is not the one in it anyway.
 */
class ProductQuoteSigner
{
    /** @var EncryptorInterface */
    private $encryptor;

    /**
     * @param EncryptorInterface $encryptor
     */
    public function __construct(EncryptorInterface $encryptor)
    {
        $this->encryptor = $encryptor;
    }

    /**
     * @param int $quoteId
     * @return string
     */
    public function sign($quoteId)
    {
        return $this->encryptor->hash((string)(int)$quoteId);
    }

    /**
     * @param mixed $quoteId
     * @param mixed $signature
     * @return bool
     */
    public function isValid($quoteId, $signature)
    {
        return (int)$quoteId > 0
            && is_string($signature)
            && $signature !== ''
            && $this->encryptor->validateHash((string)(int)$quoteId, $signature);
    }
}

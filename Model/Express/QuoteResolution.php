<?php
namespace Astound\Affirm\Model\Express;

/**
 * Outcome of QuoteResolver::resolve(): the quote Affirm's order_id points to, or one error in the shape Affirm
 * expects ({ error_code, message, fields? }).
 */
final class QuoteResolution
{
    /** @var \Magento\Quote\Model\Quote|null */
    private $quote;

    /** @var array|null */
    private $error;

    /**
     * @param \Magento\Quote\Model\Quote|null $quote
     * @param array|null $error
     */
    private function __construct($quote, $error)
    {
        $this->quote = $quote;
        $this->error = $error;
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @return self
     */
    public static function found($quote)
    {
        return new self($quote, null);
    }

    /**
     * @param string $code Error code constant from Errors
     * @param string $message
     * @param string[] $fields
     * @return self
     */
    public static function failed($code, $message, array $fields = [])
    {
        $error = ['error_code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        return new self(null, $error);
    }

    /**
     * @return bool True when the quote could not be resolved; getError() then says why
     */
    public function hasErrors()
    {
        return $this->error !== null;
    }

    /**
     * @return \Magento\Quote\Model\Quote|null Null unless resolved
     */
    public function getQuote()
    {
        return $this->quote;
    }

    /**
     * @return array|null Null when resolved; otherwise { error_code, message, fields? }
     */
    public function getError()
    {
        return $this->error;
    }
}

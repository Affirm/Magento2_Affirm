<?php
namespace Astound\Affirm\Model\Express;

use Magento\Store\Model\StoreManagerInterface;

/**
 * Checks that the currency Affirm sends is one the current store accepts. A currency the store does not accept can
 * never match an order, so this runs before the quote is looked up.
 */
class StoreCurrencyValidator
{
    /** @var StoreManagerInterface */
    private $storeManager;

    public function __construct(StoreManagerInterface $storeManager)
    {
        $this->storeManager = $storeManager;
    }

    /**
     * @param string $currency ISO 4217, any case
     * @return array|null Null when the store accepts the currency; otherwise the CURRENCY_MISMATCH error in
     *                    Affirm's shape ({ error_code, message, fields })
     */
    public function validate($currency)
    {
        $allowed = $this->storeManager->getStore()->getAvailableCurrencyCodes(true);
        if (in_array(strtoupper((string)$currency), $allowed, true)) {
            return null;
        }
        return [
            'error_code' => Errors::CURRENCY_MISMATCH,
            'message' => 'Currency is not supported by this store',
            'fields' => ['currency'],
        ];
    }
}

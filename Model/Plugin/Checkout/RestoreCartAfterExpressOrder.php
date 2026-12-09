<?php
namespace Astound\Affirm\Model\Plugin\Checkout;

use Magento\Checkout\Model\Session;

/**
 * An order placed with the product page Express button leaves the shopper's own cart alone, but the order success
 * page clears the session's quote, and a guest has no other way back to the cart. Confirm notes the cart's quote
 * id in the session; this puts it back after the clearing.
 */
class RestoreCartAfterExpressOrder
{
    /**
     * @param Session $subject
     * @param Session $result
     * @return Session
     */
    public function afterClearQuote(Session $subject, $result)
    {
        $quoteId = $subject->getAffirmExpressRestoreQuoteId();
        if ($quoteId) {
            $subject->unsAffirmExpressRestoreQuoteId();
            $subject->setQuoteId((int)$quoteId);
        }
        return $result;
    }
}

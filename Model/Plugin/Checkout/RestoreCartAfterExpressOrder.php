<?php
namespace Astound\Affirm\Model\Plugin\Checkout;

use Magento\Checkout\Model\Session;

/**
 * An order placed with the product page Express button leaves the shopper's own cart alone, but the order success
 * page clears the session's quote, and a guest has no other way back to the cart. Confirm notes the cart's quote
 * id in the session, together with the quote of the express order; this puts the cart back after the clearing of
 * that order's success page. The notes are dropped by whichever clearing comes next, so one left behind (the
 * shopper closed the tab before the success page) never restores a cart in the wake of another order.
 */
class RestoreCartAfterExpressOrder
{
    /**
     * @param Session $subject
     * @param callable $proceed
     * @return Session
     */
    public function aroundClearQuote(Session $subject, callable $proceed)
    {
        $cartQuoteId = $subject->getAffirmExpressRestoreQuoteId();
        $orderQuoteId = $subject->getAffirmExpressOrderQuoteId();
        // Cleared by the clearing itself, so read it first
        $lastSuccessQuoteId = $subject->getLastSuccessQuoteId();
        $subject->unsAffirmExpressRestoreQuoteId();
        $subject->unsAffirmExpressOrderQuoteId();

        $result = $proceed();

        if ($cartQuoteId && $orderQuoteId && (int)$lastSuccessQuoteId === (int)$orderQuoteId) {
            $subject->setQuoteId((int)$cartQuoteId);
        }
        return $result;
    }
}

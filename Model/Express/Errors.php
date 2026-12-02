<?php
namespace Astound\Affirm\Model\Express;

/**
 * Every error code and fixed error response of the Express Checkout Shipping & Totals callback, in one place.
 * Codes are what Affirm receives in `errors[].error_code`; see docs/express-checkout-shipping-totals.md
 */
final class Errors
{
    /** Caller-visible: sent to Affirm as errors[].error_code in a 422 response. */
    const ORDER_NOT_FOUND = 'ORDER_NOT_FOUND';
    const CURRENCY_MISMATCH = 'CURRENCY_MISMATCH';

    /** Reasons a signature is rejected (SignatureValidationResult::getReason()); logged, never sent to the caller. */
    const SIGNATURE_MISSING = 'SIGNATURE_MISSING';
    const API_KEY_NOT_CONFIGURED = 'API_KEY_NOT_CONFIGURED';
    const SIGNATURE_MALFORMED = 'SIGNATURE_MALFORMED';
    const SIGNATURE_MISMATCH = 'SIGNATURE_MISMATCH';
    const TIMESTAMP_OUT_OF_RANGE = 'TIMESTAMP_OUT_OF_RANGE';

    private function __construct()
    {
    }
}

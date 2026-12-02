<?php
namespace Astound\Affirm\Model\Express;

/**
 * Every error code and fixed error response of the Express Checkout Shipping & Totals callback, in one place.
 * Codes are what Affirm receives in `errors[].error_code`; see docs/express-checkout-shipping-totals.md
 */
final class Errors
{
    /** Caller-visible: sent to Affirm as errors[].error_code in a 422 response (UNAUTHORIZED in the 401 body). */
    const UNSUPPORTED_SHIPPING_ZONE = 'UNSUPPORTED_SHIPPING_ZONE';
    const INVALID_REQUEST = 'INVALID_REQUEST';
    const INVALID_SHIPPING_ADDRESS = 'INVALID_SHIPPING_ADDRESS';
    const ORDER_NOT_FOUND = 'ORDER_NOT_FOUND';
    const CURRENCY_MISMATCH = 'CURRENCY_MISMATCH';
    const INVENTORY_UNAVAILABLE = 'INVENTORY_UNAVAILABLE';
    const SHIPPING_METHOD_UNAVAILABLE = 'SHIPPING_METHOD_UNAVAILABLE';
    const INTERNAL_SERVER_ERROR = 'INTERNAL_SERVER_ERROR';
    const UNAUTHORIZED = 'UNAUTHORIZED';

    /** Reasons a signature is rejected (SignatureValidationResult::getReason()); logged, never sent to the caller. */
    const SIGNATURE_MISSING = 'SIGNATURE_MISSING';
    const API_KEY_NOT_CONFIGURED = 'API_KEY_NOT_CONFIGURED';
    const SIGNATURE_MALFORMED = 'SIGNATURE_MALFORMED';
    const SIGNATURE_MISMATCH = 'SIGNATURE_MISMATCH';
    const TIMESTAMP_OUT_OF_RANGE = 'TIMESTAMP_OUT_OF_RANGE';

    /** Message returned to the caller on a 401; the specific reason is only logged. */
    const UNAUTHORIZED_MESSAGE = 'Unauthorized request.';

    /** Complete 401 response. */
    const UNAUTHORIZED_RESPONSE = [
        'errors' => [[
            'error_code' => self::UNAUTHORIZED,
            'message' => self::UNAUTHORIZED_MESSAGE,
        ]],
    ];

    const INTERNAL_SERVER_ERROR_MESSAGE = 'Unexpected error';

    /** Complete 500 response for an unexpected failure; the real message is only logged. */
    const INTERNAL_SERVER_ERROR_RESPONSE = [
        'errors' => [[
            'error_code' => self::INTERNAL_SERVER_ERROR,
            'message' => self::INTERNAL_SERVER_ERROR_MESSAGE,
        ]],
    ];

    private function __construct()
    {
    }
}

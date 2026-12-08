<?php
namespace Astound\Affirm\Controller\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\ShippingAddress;

/**
 * The parsed body of the Shipping & Totals callback: { "order_id", "currency", "shipping": { line1, line2?, city,
 * state, zipcode, country } }. fromJson() and fromPayload() never throw: a bad body gives a request that is not
 * valid and lists every problem found, in the shape Affirm expects ({ error_code, message, fields? }). Check
 * isValid() first: the getters of the request itself throw when it is not valid.
 */
final class ShippingTotalsRequest
{
    /** Shipping fields that must be present as non-empty strings (line2 is optional). */
    const REQUIRED_SHIPPING_FIELDS = ['line1', 'city', 'state', 'zipcode', 'country'];

    /** @var string */
    private $orderId;

    /** @var string */
    private $currency;

    /** @var ShippingAddress|null */
    private $shipping;

    /** @var array[] */
    private $errors;

    /**
     * @param string $orderId
     * @param string $currency
     * @param ShippingAddress|null $shipping
     * @param array[] $errors
     */
    private function __construct($orderId, $currency, $shipping, array $errors)
    {
        $this->orderId = $orderId;
        $this->currency = $currency;
        $this->shipping = $shipping;
        $this->errors = $errors;
    }

    /**
     * @param string $rawBody The request body as received
     * @return self Valid when getErrors() is empty
     */
    public static function fromJson($rawBody)
    {
        $payload = json_decode((string)$rawBody, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return self::invalid([self::error(Errors::INVALID_REQUEST, 'Request body is not valid JSON')]);
        }
        return self::fromPayload($payload);
    }

    /**
     * @param mixed $payload Decoded JSON body
     * @return self Valid when getErrors() is empty
     */
    public static function fromPayload($payload)
    {
        if (!is_array($payload)) {
            return self::invalid([self::error(Errors::INVALID_REQUEST, 'Request body must be a JSON object')]);
        }

        $errors = [];
        if (!self::isFilled($payload['order_id'] ?? null)) {
            $errors[] = self::error(Errors::INVALID_REQUEST, 'order_id is required', ['order_id']);
        }
        if (!self::isFilled($payload['currency'] ?? null)) {
            $errors[] = self::error(Errors::INVALID_REQUEST, 'currency is required', ['currency']);
        }

        if (!isset($payload['shipping']) || !is_array($payload['shipping'])) {
            $errors[] = self::error(
                Errors::INVALID_SHIPPING_ADDRESS,
                'Shipping address is missing or malformed',
                ['shipping']
            );
        } else {
            $missing = [];
            foreach (self::REQUIRED_SHIPPING_FIELDS as $field) {
                if (!self::isFilled($payload['shipping'][$field] ?? null)) {
                    $missing[] = 'shipping.' . $field;
                }
            }
            if ($missing) {
                $errors[] = self::error(
                    Errors::INVALID_SHIPPING_ADDRESS,
                    'Shipping address is missing or malformed',
                    $missing
                );
            }
        }

        if ($errors) {
            return self::invalid($errors);
        }
        return new self($payload['order_id'], $payload['currency'], ShippingAddress::fromArray($payload['shipping']), []);
    }

    /**
     * @return bool
     */
    public function isValid()
    {
        return !$this->errors;
    }

    /**
     * @return array[] Each { error_code, message, fields? }, ready to send as the "errors" of a 422 body
     */
    public function getErrors()
    {
        return $this->errors;
    }

    /**
     * @return string
     * @throws \LogicException When the request is not valid
     */
    public function getOrderId()
    {
        $this->assertValid();
        return $this->orderId;
    }

    /**
     * @return string Currency exactly as the caller sent it
     * @throws \LogicException When the request is not valid
     */
    public function getCurrency()
    {
        $this->assertValid();
        return $this->currency;
    }

    /**
     * @return ShippingAddress
     * @throws \LogicException When the request is not valid
     */
    public function getShipping()
    {
        $this->assertValid();
        return $this->shipping;
    }

    /**
     * An invalid request holds no order, currency or address, so reading them is a mistake in the caller.
     *
     * @throws \LogicException
     */
    private function assertValid()
    {
        if ($this->errors) {
            throw new \LogicException('The request is not valid: check isValid() before reading it');
        }
    }

    /**
     * A value counts as sent when it is a string with something other than whitespace in it. empty() is not used:
     * it would reject "0" (a valid city or zipcode) and accept a string of spaces.
     *
     * @param mixed $value
     * @return bool
     */
    private static function isFilled($value)
    {
        return is_string($value) && trim($value) !== '';
    }

    /**
     * @param array[] $errors
     * @return self
     */
    private static function invalid(array $errors)
    {
        return new self('', '', null, $errors);
    }

    /**
     * @param string $code
     * @param string $message
     * @param string[] $fields
     * @return array
     */
    private static function error($code, $message, array $fields = [])
    {
        $error = ['error_code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        return $error;
    }
}

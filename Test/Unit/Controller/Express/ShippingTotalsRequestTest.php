<?php
namespace Astound\Affirm\Test\Unit\Controller\Express;

use Astound\Affirm\Controller\Express\ShippingTotalsRequest;
use Astound\Affirm\Model\Express\Errors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShippingTotalsRequestTest extends TestCase
{
    private function payload(array $override = []): array
    {
        return array_replace_recursive([
            'order_id' => '000000017',
            'currency' => 'USD',
            'shipping' => [
                'line1' => '650 California St',
                'line2' => 'Floor 12',
                'city' => 'San Francisco',
                'state' => 'CA',
                'zipcode' => '94108',
                'country' => 'USA',
            ],
        ], $override);
    }

    private function error(string $code, string $message, array $fields = []): array
    {
        $error = ['error_code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        return $error;
    }

    private function addressError(array $fields): array
    {
        return $this->error(Errors::INVALID_SHIPPING_ADDRESS, 'Shipping address is missing or malformed', $fields);
    }

    private function assertErrors($payload, array $expected): void
    {
        $request = ShippingTotalsRequest::fromPayload($payload);

        $this->assertFalse($request->isValid());
        $this->assertSame($expected, $request->getErrors());
    }

    public function testValidPayloadHasNoErrorsAndExposesItsFields()
    {
        $request = ShippingTotalsRequest::fromPayload($this->payload());

        $this->assertTrue($request->isValid());
        $this->assertSame([], $request->getErrors());
        $this->assertSame('000000017', $request->getOrderId());
        $this->assertSame('USD', $request->getCurrency());
        $shipping = $request->getShipping();
        $this->assertSame(
            ['650 California St', 'Floor 12', 'San Francisco', 'CA', '94108', 'USA'],
            [
                $shipping->getLine1(),
                $shipping->getLine2(),
                $shipping->getCity(),
                $shipping->getState(),
                $shipping->getZipcode(),
                $shipping->getCountry(),
            ]
        );
    }

    public function testZeroIsAValidValueForTheTextFields()
    {
        $request = ShippingTotalsRequest::fromPayload($this->payload([
            'order_id' => '0',
            'shipping' => ['city' => '0', 'zipcode' => '0'],
        ]));

        $this->assertTrue($request->isValid());
        $this->assertSame('0', $request->getShipping()->getZipcode());
    }

    public function testWhitespaceOnlyValuesCountAsMissing()
    {
        $this->assertErrors(
            $this->payload([
                'order_id' => '   ',
                'currency' => "\t",
                'shipping' => ['line1' => '  ', 'city' => ' '],
            ]),
            [
                $this->error(Errors::INVALID_REQUEST, 'order_id is required', ['order_id']),
                $this->error(Errors::INVALID_REQUEST, 'currency is required', ['currency']),
                $this->addressError(['shipping.line1', 'shipping.city']),
            ]
        );
    }

    public function testCurrencyIsKeptExactlyAsSent()
    {
        $request = ShippingTotalsRequest::fromPayload($this->payload(['currency' => 'usd']));

        $this->assertSame('usd', $request->getCurrency());
    }

    public function testLine2IsOptional()
    {
        $payload = $this->payload();
        unset($payload['shipping']['line2']);

        $request = ShippingTotalsRequest::fromPayload($payload);

        $this->assertTrue($request->isValid());
        $this->assertNull($request->getShipping()->getLine2());
    }

    public function testAnInvalidRequestExposesNothingButItsErrors()
    {
        $request = ShippingTotalsRequest::fromPayload(null);

        $this->assertFalse($request->isValid());
        $this->assertNotEmpty($request->getErrors());
    }

    #[DataProvider('getters')]
    public function testTheGettersOfAnInvalidRequestThrow(string $getter)
    {
        $request = ShippingTotalsRequest::fromPayload(null);

        $this->expectException(\LogicException::class);
        $request->$getter();
    }

    public static function getters(): array
    {
        return ['order id' => ['getOrderId'], 'currency' => ['getCurrency'], 'shipping' => ['getShipping']];
    }

    public function testFromJsonReadsAValidBody()
    {
        $request = ShippingTotalsRequest::fromJson(json_encode($this->payload()));

        $this->assertTrue($request->isValid());
        $this->assertSame('000000017', $request->getOrderId());
    }

    public function testFromJsonReportsABodyThatIsNotValidJson()
    {
        $truncated = substr(json_encode($this->payload()), 0, 40);

        $request = ShippingTotalsRequest::fromJson($truncated);

        $this->assertFalse($request->isValid());
        $this->assertSame(
            [$this->error(Errors::INVALID_REQUEST, 'Request body is not valid JSON')],
            $request->getErrors()
        );
    }

    #[DataProvider('validJsonThatIsNotAnObject')]
    public function testFromJsonReportsValidJsonThatIsNotAnObject(string $rawBody)
    {
        $request = ShippingTotalsRequest::fromJson($rawBody);

        $this->assertFalse($request->isValid());
        $this->assertSame(
            [$this->error(Errors::INVALID_REQUEST, 'Request body must be a JSON object')],
            $request->getErrors()
        );
    }

    public static function validJsonThatIsNotAnObject(): array
    {
        return [
            'null' => ['null'],
            'number' => ['17'],
            'string' => ['"order"'],
            'boolean' => ['true'],
        ];
    }

    #[DataProvider('bodiesThatAreNotAnObject')]
    public function testBodyThatIsNotAnObjectIsInvalidRequest($payload)
    {
        $this->assertErrors($payload, [$this->error(Errors::INVALID_REQUEST, 'Request body must be a JSON object')]);
    }

    public static function bodiesThatAreNotAnObject(): array
    {
        return [
            'invalid json decodes to null' => [null],
            'string' => ['order'],
            'number' => [17],
            'boolean' => [true],
        ];
    }

    #[DataProvider('unusableValues')]
    public function testUnusableOrderIdIsInvalidRequest($orderId)
    {
        $this->assertErrors(
            $this->payload(['order_id' => $orderId]),
            [$this->error(Errors::INVALID_REQUEST, 'order_id is required', ['order_id'])]
        );
    }

    public function testMissingOrderIdIsInvalidRequest()
    {
        $payload = $this->payload();
        unset($payload['order_id']);

        $this->assertErrors(
            $payload,
            [$this->error(Errors::INVALID_REQUEST, 'order_id is required', ['order_id'])]
        );
    }

    #[DataProvider('unusableValues')]
    public function testUnusableCurrencyIsInvalidRequest($currency)
    {
        $this->assertErrors(
            $this->payload(['currency' => $currency]),
            [$this->error(Errors::INVALID_REQUEST, 'currency is required', ['currency'])]
        );
    }

    public function testMissingCurrencyIsInvalidRequest()
    {
        $payload = $this->payload();
        unset($payload['currency']);

        $this->assertErrors(
            $payload,
            [$this->error(Errors::INVALID_REQUEST, 'currency is required', ['currency'])]
        );
    }

    public static function unusableValues(): array
    {
        return [
            'empty string' => [''],
            'null' => [null],
            'number' => [17],
            'array' => [['a']],
        ];
    }

    #[DataProvider('shippingThatIsNotAnObject')]
    public function testShippingThatIsNotAnObjectIsInvalidShippingAddress($shipping)
    {
        $payload = $this->payload();
        $payload['shipping'] = $shipping;

        $this->assertErrors($payload, [$this->addressError(['shipping'])]);
    }

    public function testMissingShippingIsInvalidShippingAddress()
    {
        $payload = $this->payload();
        unset($payload['shipping']);

        $this->assertErrors($payload, [$this->addressError(['shipping'])]);
    }

    public static function shippingThatIsNotAnObject(): array
    {
        return [
            'null' => [null],
            'string' => ['650 California St'],
            'number' => [94108],
            'boolean' => [true],
        ];
    }

    public function testMissingShippingFieldsAreListedInOrder()
    {
        $payload = $this->payload();
        unset($payload['shipping']['zipcode'], $payload['shipping']['city']);

        $this->assertErrors($payload, [$this->addressError(['shipping.city', 'shipping.zipcode'])]);
    }

    #[DataProvider('requiredShippingFields')]
    public function testEachRequiredShippingFieldIsRequired(string $field)
    {
        $payload = $this->payload();
        unset($payload['shipping'][$field]);

        $this->assertErrors($payload, [$this->addressError(['shipping.' . $field])]);
    }

    #[DataProvider('requiredShippingFields')]
    public function testEmptyOrNonStringShippingFieldCountsAsMissing(string $field)
    {
        $empty = $this->payload();
        $empty['shipping'][$field] = '';
        $this->assertErrors($empty, [$this->addressError(['shipping.' . $field])]);

        $number = $this->payload();
        $number['shipping'][$field] = 12345;
        $this->assertErrors($number, [$this->addressError(['shipping.' . $field])]);
    }

    public static function requiredShippingFields(): array
    {
        return array_map(
            function ($field) {
                return [$field];
            },
            ShippingTotalsRequest::REQUIRED_SHIPPING_FIELDS
        );
    }

    public function testEveryProblemIsReportedTogetherInFieldOrder()
    {
        $payload = $this->payload(['order_id' => '', 'currency' => '']);
        unset($payload['shipping']['city']);

        $this->assertErrors($payload, [
            $this->error(Errors::INVALID_REQUEST, 'order_id is required', ['order_id']),
            $this->error(Errors::INVALID_REQUEST, 'currency is required', ['currency']),
            $this->addressError(['shipping.city']),
        ]);
    }

    public function testShippingThatIsNotAnObjectDoesNotAlsoListItsFields()
    {
        $payload = $this->payload();
        $payload['shipping'] = 'nowhere';

        $this->assertErrors($payload, [$this->addressError(['shipping'])]);
    }
}

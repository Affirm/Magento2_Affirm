<?php
namespace Astound\Affirm\Test\Unit\Controller\Express;

use Astound\Affirm\Controller\Express\ShippingTotals;
use Astound\Affirm\Helper\Currency;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\QuoteResolution;
use Astound\Affirm\Model\Express\QuoteResolver;
use Astound\Affirm\Model\Express\ShippingTotalsCalculator;
use Astound\Affirm\Model\Express\AffirmSignatureValidator;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\CountryFactory;
use Magento\Directory\Model\RegionFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Magento\Framework\Translate\InlineInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Drives the whole Shipping & Totals call the way Affirm makes it: HTTP headers and raw body in, real signature
 * validation, payload validation and shipping calculation, status code and JSON body out. Only Magento's
 * persistence (quote lookup) and request/response plumbing are replaced.
 */
class ShippingTotalsTest extends TestCase
{
    private const KEY = 'private-key';
    private const CA_KEY = 'private-key-ca';

    /** @var int|null */
    private $status;

    /** @var array|null */
    private $body;

    /** @var string[] Headers set on the response when the result is rendered, by name */
    private $headers = [];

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

    private function signature(string $body, ?int $timestamp = null, string $key = self::KEY): string
    {
        $timestamp = $timestamp ?? time();
        // Affirm's real header: t=<ts>,v0=<older key hash>[=<newer key hash>]
        return 't=' . $timestamp . ',v0=' . hash_hmac('sha512', $timestamp . '.' . $body, $key);
    }

    private function rate(): DataObject
    {
        return new DataObject([
            'carrier' => 'flatrate',
            'method' => 'flatrate',
            'carrier_title' => 'Flat Rate',
            'method_title' => 'Fixed',
        ]);
    }

    private function quote(array $rates, array $items = [], string $allowedCountries = 'US,CA'): DataObject
    {
        $store = new class($allowedCountries) extends DataObject {
            private $allowed;

            public function __construct($allowed)
            {
                parent::__construct();
                $this->allowed = $allowed;
            }

            public function getConfig($path)
            {
                return $this->allowed;
            }
        };

        $address = new class($rates) extends DataObject {
            private $rates;

            public function __construct($rates)
            {
                parent::__construct(['base_shipping_amount' => 5.0, 'base_tax_amount' => 1.64]);
                $this->rates = $rates;
            }

            public function collectShippingRates()
            {
                return $this;
            }

            public function getGroupedAllShippingRates()
            {
                return $this->rates;
            }
        };

        return new class($address, $store, $items) extends DataObject {
            private $address;
            private $billing;
            private $store;
            private $items;

            public function __construct($address, $store, $items)
            {
                parent::__construct();
                $this->address = $address;
                $this->store = $store;
                $this->items = $items;
            }

            public function getShippingAddress()
            {
                return $this->address;
            }

            public function getBillingAddress()
            {
                return $this->billing ?? $this->billing = new DataObject();
            }

            public function getStore()
            {
                return $this->store;
            }

            public function getAllItems()
            {
                return $this->items;
            }

            public function collectTotals()
            {
                return $this;
            }

            public function getBaseGrandTotal()
            {
                return 28.64;
            }

            public function getBaseSubtotalWithDiscount()
            {
                return 22.0;
            }
        };
    }

    private function calculator(?string $countryId = 'US'): ShippingTotalsCalculator
    {
        $country = new class($countryId) extends DataObject {
            public function __construct($id)
            {
                parent::__construct(['country_id' => $id]);
            }

            public function loadByCode($code)
            {
                return $this;
            }
        };
        $countryFactory = $this->createMock(CountryFactory::class);
        $countryFactory->method('create')->willReturn($country);

        $region = new class extends DataObject {
            public function __construct()
            {
                parent::__construct(['id' => 12, 'name' => 'California']);
            }

            public function loadByCode($code, $countryId)
            {
                return $this;
            }

            public function loadByName($name, $countryId)
            {
                return $this;
            }
        };
        $regionFactory = $this->createMock(RegionFactory::class);
        $regionFactory->method('create')->willReturn($region);

        return new ShippingTotalsCalculator(
            $countryFactory,
            $regionFactory,
            new Currency(),
            $this->createMock(DirectoryHelper::class),
            $this->createMock(Logger::class)
        );
    }

    /**
     * Make the call and return [status, body].
     *
     * @param string|null $rawBody raw request body (defaults to the encoded default payload)
     * @param array $headers request headers, defaults to a valid JSON content type and signature
     * @param \Throwable|null $resolverThrows thrown by the quote lookup (an unexpected failure)
     * @param \Closure|null $configureLogger receives the Logger mock to set expectations on
     * @param array|null $resolverError error the quote lookup returns instead of a quote
     */
    private function call(
        ?string $rawBody = null,
        ?array $headers = null,
        ?DataObject $quote = null,
        bool $expressEnabled = true,
        ?string $countryId = 'US',
        ?\Throwable $resolverThrows = null,
        ?\Closure $configureLogger = null,
        ?array $resolverError = null
    ): array {
        $rawBody = $rawBody ?? json_encode($this->payload());
        $headers = $headers ?? [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($rawBody),
        ];

        $request = $this->createMock(Http::class);
        $request->method('getHeader')->willReturnCallback(fn($name) => $headers[$name] ?? false);
        $request->method('getContent')->willReturn($rawBody);

        $this->status = null;
        $this->body = null;
        $this->headers = [];
        // The real Json result, so that what is asserted is what Magento would send
        $json = new Json($this->createMock(InlineInterface::class), new JsonSerializer());
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $config = $this->createMock(Config::class);
        $config->method('isExpressCheckoutEnabled')->willReturn($expressEnabled);
        // The store's own currency is USD; the CAD key is for a request that says CAD
        $config->method('getPrivateApiKey')->willReturn(self::KEY);
        $config->method('getPrivateApiKeyForCurrency')->willReturnCallback(
            fn($currency) => $currency === 'CAD' ? self::CA_KEY : self::KEY
        );

        $resolver = $this->createMock(QuoteResolver::class);
        if ($resolverThrows) {
            $resolver->method('resolve')->willThrowException($resolverThrows);
        } elseif ($resolverError) {
            $resolver->method('resolve')->willReturn(QuoteResolution::failed(
                $resolverError['error_code'],
                $resolverError['message'],
                $resolverError['fields'] ?? []
            ));
        } else {
            $resolver->method('resolve')->willReturn(
                QuoteResolution::found($quote ?? $this->quote([[$this->rate()]]))
            );
        }
        $logger = $this->createMock(Logger::class);
        if ($configureLogger) {
            $configureLogger($logger);
        }

        $controller = new ShippingTotals(
            $request,
            $jsonFactory,
            $config,
            new AffirmSignatureValidator(),
            $resolver,
            $this->calculator($countryId),
            $logger
        );
        $this->render($controller->execute());

        return [$this->status, $this->body];
    }

    /**
     * Render the controller's result onto a response double and keep what it sets: status, headers and JSON body.
     */
    private function render(Json $result): void
    {
        $response = $this->createMock(HttpResponse::class);
        $response->method('setHttpResponseCode')->willReturnCallback(function ($code) use ($response) {
            $this->status = $code;
            return $response;
        });
        $response->method('setHeader')->willReturnCallback(function ($name, $value) use ($response) {
            $this->headers[$name] = $value;
            return $response;
        });
        $response->method('setBody')->willReturnCallback(function ($body) use ($response) {
            $this->body = json_decode($body, true);
            return $response;
        });
        $result->renderResult($response);
    }

    private function assertJsonResponse(): void
    {
        $this->assertSame('application/json', $this->headers['Content-Type'] ?? null);
    }

    /**
     * The response is the one error with this code, message and (when given) fields, in the status given.
     */
    private function assertError(string $code, string $message, ?array $fields = null, int $status = 422): void
    {
        $this->assertSame($status, $this->status);
        $this->assertJsonResponse();
        $this->assertCount(1, $this->body['errors']);
        $error = $this->body['errors'][0];
        $this->assertSame($code, $error['error_code']);
        $this->assertSame($message, $error['message']);
        if ($fields !== null) {
            $this->assertSame($fields, $error['fields'] ?? null);
        }
    }

    private function assertUnauthorized(): void
    {
        $this->assertSame(401, $this->status);
        $this->assertJsonResponse();
        $this->assertSame(Errors::UNAUTHORIZED_RESPONSE, $this->body);
    }

    /**
     * A correctly signed JSON call for a known order answers 200 with the order id, uppercase currency, the
     * subtotal and one shipping option carrying its amount, tax and total in minor units.
     */
    public function testValidCallReturnsShippingOptionsAndTotals(): void
    {
        $this->call();

        $this->assertSame(200, $this->status);
        $this->assertJsonResponse();
        $this->assertSame([
            'order_id' => '000000017',
            'currency' => 'USD',
            'subtotal' => 2200,
            'shipping_options' => [[
                'shipping_type' => 'flatrate_flatrate',
                'shipping_label' => 'Flat Rate - Fixed',
                'shipping_amount' => 500,
                'tax_amount' => 164,
                'total' => 2864,
            ]],
        ], $this->body);
    }

    /**
     * A currency sent in lowercase (usd) is accepted and echoed back as USD.
     */
    public function testCurrencyIsReturnedUppercase(): void
    {
        $this->call(json_encode($this->payload(['currency' => 'usd'])));

        $this->assertSame(200, $this->status);
        $this->assertSame('USD', $this->body['currency']);
    }

    /**
     * When the address has rates from two carriers, the response lists one shipping option per rate, in order.
     */
    public function testMultipleRatesReturnOneOptionEach(): void
    {
        $second = new DataObject([
            'carrier' => 'tablerate',
            'method' => 'bestway',
            'carrier_title' => 'Best Way',
            'method_title' => 'Table Rate',
        ]);
        $this->call(quote: $this->quote([[$this->rate()], [$second]]));

        $this->assertSame(200, $this->status);
        $this->assertSame(
            ['flatrate_flatrate', 'tablerate_bestway'],
            array_column($this->body['shipping_options'], 'shipping_type')
        );
    }

    /**
     * A rate that came back with an error message (a carrier that is down) is left out; the working rate is still
     * offered.
     */
    public function testRatesWithErrorsAreSkipped(): void
    {
        $broken = new DataObject(['carrier' => 'ups', 'method' => '2day', 'error_message' => 'down']);
        $this->call(quote: $this->quote([[$broken, $this->rate()]]));

        $this->assertSame(200, $this->status);
        $this->assertSame(['flatrate_flatrate'], array_column($this->body['shipping_options'], 'shipping_type'));
    }

    /**
     * With Express Checkout disabled for the website the endpoint answers 404 with an empty body.
     */
    public function testDisabledExpressCheckoutReturns404(): void
    {
        $this->call(expressEnabled: false);

        $this->assertSame(404, $this->status);
        $this->assertSame([], $this->body);
    }

    /**
     * A request whose Content-Type is not application/json answers 415 with an empty body, even though it is
     * signed.
     */
    public function testNonJsonContentTypeReturns415(): void
    {
        $body = json_encode($this->payload());
        $this->call($body, headers: [
            'Content-Type' => 'text/plain',
            AffirmSignatureValidator::HEADER => $this->signature($body),
        ]);

        $this->assertSame(415, $this->status);
        $this->assertSame([], $this->body);
    }

    /**
     * An X-Affirm-Signature header that carries two hashes (v0=<older>=<newer>, sent while Affirm rotates keys) is
     * accepted when one of them matches our key.
     */
    public function testSignatureHeaderWithTwoRotatedKeysIsAccepted(): void
    {
        $body = json_encode($this->payload());
        $t = time();
        $older = hash_hmac('sha512', $t . '.' . $body, 'rotated-out-key');
        $newer = hash_hmac('sha512', $t . '.' . $body, self::KEY);
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => 't=' . $t . ',v0=' . $older . '=' . $newer,
        ]);

        $this->assertSame(200, $this->status);
    }

    /**
     * A request with no X-Affirm-Signature header answers 401 with the generic UNAUTHORIZED body.
     */
    public function testMissingSignatureReturns401WithGenericBody(): void
    {
        $this->call(headers: ['Content-Type' => 'application/json']);

        $this->assertUnauthorized();
    }

    /**
     * A signature made with a different key answers 401 with the generic UNAUTHORIZED body.
     */
    public function testSignatureFromAnotherKeyReturns401(): void
    {
        $body = json_encode($this->payload());
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($body, key: 'some-other-key'),
        ]);

        $this->assertUnauthorized();
    }

    /**
     * A CAD checkout is signed with the CA key even when the store's own currency, which is all a callback without a
     * session can see, is USD.
     */
    public function testRequestInCadIsCheckedAgainstTheCaKey(): void
    {
        $body = json_encode($this->payload(['currency' => 'CAD']));
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($body, key: self::CA_KEY),
        ]);

        $this->assertSame(200, $this->status);
    }

    public function testRequestInCadSignedWithTheUsKeyReturns401(): void
    {
        $body = json_encode($this->payload(['currency' => 'CAD']));
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($body, key: self::KEY),
        ]);

        $this->assertUnauthorized();
    }

    public function testCurrencyIsReadCaseInsensitivelyToPickTheKey(): void
    {
        $body = json_encode($this->payload(['currency' => 'cad']));
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($body, key: self::CA_KEY),
        ]);

        $this->assertSame(200, $this->status);
    }

    /**
     * Without a usable currency the store's own key is used, and the request is then rejected as invalid.
     */
    #[DataProvider('unusableCurrencies')]
    public function testBodyWithoutAUsableCurrencyIsCheckedAgainstTheStoresKey($currency): void
    {
        $payload = $this->payload();
        $payload['currency'] = $currency;
        $body = json_encode($payload);
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($body, key: self::KEY),
        ]);

        $this->assertSame(422, $this->status);
        $this->assertSame(Errors::INVALID_REQUEST, $this->body['errors'][0]['error_code']);
    }

    public static function unusableCurrencies(): array
    {
        return ['empty' => [''], 'a number' => [1], 'an array' => [['CAD']], 'null' => [null]];
    }

    /**
     * The specific reason a signature was rejected (SIGNATURE_MISMATCH) is written to the log, without our key,
     * while the caller still only gets the generic 401 body.
     */
    public function testRejectedSignatureIsLoggedWithItsReasonButTheResponseStaysGeneric(): void
    {
        $body = json_encode($this->payload());
        $this->call(
            $body,
            headers: [
                'Content-Type' => 'application/json',
                AffirmSignatureValidator::HEADER => $this->signature($body, key: 'some-other-key'),
            ],
            configureLogger: function ($logger) {
                $logger->expects($this->once())->method('warning')->with(
                    $this->logicalAnd(
                        $this->stringContains(Errors::SIGNATURE_MISMATCH),
                        $this->stringContains('Signature does not match'),
                        $this->logicalNot($this->stringContains(self::KEY))
                    )
                );
            }
        );

        $this->assertUnauthorized();
    }

    /**
     * A body changed after it was signed (a different zipcode) no longer matches the signature and answers 401.
     */
    public function testTamperedBodyReturns401(): void
    {
        $signed = json_encode($this->payload());
        $tampered = json_encode($this->payload(['shipping' => ['zipcode' => '00000']]));
        $this->call($tampered, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($signed),
        ]);

        $this->assertUnauthorized();
    }

    /**
     * A signature whose timestamp is an hour old is outside the tolerance and answers 401.
     */
    public function testStaleTimestampReturns401(): void
    {
        $body = json_encode($this->payload());
        $this->call($body, headers: [
            'Content-Type' => 'application/json',
            AffirmSignatureValidator::HEADER => $this->signature($body, timestamp: time() - 3600),
        ]);

        $this->assertUnauthorized();
    }

    /**
     * A body that is not valid JSON answers 422 INVALID_REQUEST, saying so.
     */
    public function testMalformedJsonBodyReturnsInvalidRequest(): void
    {
        $this->call('not json');

        $this->assertError(Errors::INVALID_REQUEST, 'Request body is not valid JSON');
    }

    /**
     * A body that is valid JSON but not an object (here a number) answers 422 INVALID_REQUEST, saying it must be an
     * object.
     */
    public function testValidJsonThatIsNotAnObjectReturnsInvalidRequest(): void
    {
        $this->call('17');

        $this->assertError(Errors::INVALID_REQUEST, 'Request body must be a JSON object');
    }

    /**
     * A body without order_id answers 422 INVALID_REQUEST, naming the order_id field.
     */
    public function testMissingOrderIdReturnsInvalidRequest(): void
    {
        $payload = $this->payload();
        unset($payload['order_id']);
        $this->call(json_encode($payload));

        $this->assertError(Errors::INVALID_REQUEST, 'order_id is required', ['order_id']);
    }

    /**
     * A body without currency answers 422 INVALID_REQUEST, naming the currency field.
     */
    public function testMissingCurrencyReturnsInvalidRequest(): void
    {
        $payload = $this->payload();
        unset($payload['currency']);
        $this->call(json_encode($payload));

        $this->assertError(Errors::INVALID_REQUEST, 'currency is required', ['currency']);
    }

    /**
     * A body with several problems (no order_id, no currency, no shipping city) is answered with one 422 that
     * lists every error, and one warning is logged that names them all.
     */
    public function testEveryProblemInTheBodyIsReportedInOne422(): void
    {
        $payload = $this->payload();
        unset($payload['order_id'], $payload['currency'], $payload['shipping']['city']);

        $this->call(json_encode($payload), configureLogger: function ($logger) {
            $logger->expects($this->once())->method('warning')->with(
                $this->logicalAnd(
                    $this->stringContains('INVALID_REQUEST - order_id is required'),
                    $this->stringContains('INVALID_REQUEST - currency is required'),
                    $this->stringContains('INVALID_SHIPPING_ADDRESS')
                )
            );
        });

        $this->assertSame(422, $this->status);
        $this->assertSame(
            [
                [
                    'error_code' => Errors::INVALID_REQUEST,
                    'message' => 'order_id is required',
                    'fields' => ['order_id'],
                ],
                [
                    'error_code' => Errors::INVALID_REQUEST,
                    'message' => 'currency is required',
                    'fields' => ['currency'],
                ],
                [
                    'error_code' => Errors::INVALID_SHIPPING_ADDRESS,
                    'message' => 'Shipping address is missing or malformed',
                    'fields' => ['shipping.city'],
                ],
            ],
            $this->body['errors']
        );
    }

    /**
     * Missing required shipping fields (city, zipcode) answer 422 INVALID_SHIPPING_ADDRESS, naming each missing
     * field as shipping.<field>.
     */
    public function testMissingShippingFieldsAreListed(): void
    {
        $payload = $this->payload();
        unset($payload['shipping']['zipcode'], $payload['shipping']['city']);
        $this->call(json_encode($payload));

        $this->assertError(
            Errors::INVALID_SHIPPING_ADDRESS,
            'Shipping address is missing or malformed',
            ['shipping.city', 'shipping.zipcode']
        );
    }

    /**
     * A body with no shipping object answers 422 INVALID_SHIPPING_ADDRESS, naming the shipping field.
     */
    public function testMissingShippingObjectReturnsInvalidShippingAddress(): void
    {
        $payload = $this->payload();
        unset($payload['shipping']);
        $this->call(json_encode($payload));

        $this->assertError(Errors::INVALID_SHIPPING_ADDRESS, 'Shipping address is missing or malformed', ['shipping']);
    }

    /**
     * A shipping value that is not an object (null, a string, a number, a boolean) answers 422
     * INVALID_SHIPPING_ADDRESS instead of failing while the fields are read.
     */
    #[DataProvider('shippingThatIsNotAnObject')]
    public function testShippingThatIsNotAnObjectReturnsInvalidShippingAddress($shipping): void
    {
        $payload = $this->payload();
        $payload['shipping'] = $shipping;
        $this->call(json_encode($payload));

        $this->assertError(Errors::INVALID_SHIPPING_ADDRESS, 'Shipping address is missing or malformed', ['shipping']);
    }

    /**
     * Shipping values that are not an object, for testShippingThatIsNotAnObjectReturnsInvalidShippingAddress.
     */
    public static function shippingThatIsNotAnObject(): array
    {
        return [
            'null' => [null],
            'string' => ['650 California St'],
            'number' => [94108],
            'boolean' => [true],
        ];
    }

    /**
     * When no active quote matches the order_id, the endpoint answers 422 ORDER_NOT_FOUND, naming the order_id
     * field.
     */
    public function testUnknownOrderReturnsOrderNotFound(): void
    {
        $this->call(resolverError: [
            'error_code' => Errors::ORDER_NOT_FOUND,
            'message' => 'No active order',
            'fields' => ['order_id'],
        ]);

        $this->assertError(Errors::ORDER_NOT_FOUND, 'No active order', ['order_id']);
    }

    /**
     * An address for which the store has no shipping rate answers 422 SHIPPING_METHOD_UNAVAILABLE.
     */
    public function testNoShippingRatesReturnsShippingMethodUnavailable(): void
    {
        $this->call(quote: $this->quote([]));

        $this->assertError(Errors::SHIPPING_METHOD_UNAVAILABLE, 'No shipping options available for this address');
    }

    /**
     * A country code Magento does not know answers 422 INVALID_SHIPPING_ADDRESS, naming shipping.country.
     */
    public function testUnknownCountryReturnsInvalidShippingAddress(): void
    {
        $this->call(countryId: null);

        $this->assertError(Errors::INVALID_SHIPPING_ADDRESS, 'Unknown country', ['shipping.country']);
    }

    /**
     * A known country that is not in the store's allowed countries answers 422 UNSUPPORTED_SHIPPING_ZONE, naming
     * shipping.country.
     */
    public function testCountryTheStoreDoesNotShipToReturnsUnsupportedZone(): void
    {
        $this->call(quote: $this->quote([[$this->rate()]], allowedCountries: 'CA'));

        $this->assertError(
            Errors::UNSUPPORTED_SHIPPING_ZONE,
            'Shipping to this country is not supported',
            ['shipping.country']
        );
    }

    /**
     * A quote item that Magento flags as unavailable answers 422 INVENTORY_UNAVAILABLE.
     */
    public function testOutOfStockItemReturnsInventoryUnavailable(): void
    {
        $item = new DataObject(['has_error' => true]);
        $this->call(quote: $this->quote([[$this->rate()]], items: [$item]));

        $this->assertError(Errors::INVENTORY_UNAVAILABLE, 'One or more items are unavailable');
    }

    /**
     * An unexpected exception (the database is down) answers 500 INTERNAL_SERVER_ERROR with a generic message, so
     * Affirm can retry, and the real message is logged with the exception itself, for its class and trace.
     */
    public function testUnexpectedFailureReturnsInternalServerErrorAndLogsIt(): void
    {
        $failure = new \RuntimeException('db is down');
        $this->call(
            resolverThrows: $failure,
            configureLogger: function ($logger) use ($failure) {
                $logger->expects($this->once())->method('error')->with(
                    $this->stringContains('db is down'),
                    ['exception' => $failure]
                );
            }
        );

        $this->assertError(Errors::INTERNAL_SERVER_ERROR, 'Unexpected error', status: 500);
    }
}

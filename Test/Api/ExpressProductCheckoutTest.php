<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Api;

use Magento\Bundle\Test\Fixture\Link as BundleSelectionFixture;
use Magento\Bundle\Test\Fixture\Option as BundleOptionFixture;
use Magento\Bundle\Test\Fixture\Product as BundleProductFixture;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Catalog\Test\Fixture\ProductStock as ProductStockFixture;
use Magento\ConfigurableProduct\Test\Fixture\Attribute as AttributeFixture;
use Magento\ConfigurableProduct\Test\Fixture\Product as ConfigurableProductFixture;
use Magento\Framework\Webapi\Rest\Request;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\HttpClient\CurlClient;
use Magento\TestFramework\TestCase\WebapiAbstract;

/**
 * REST tests of the product page Express Checkout route, POST /V1/affirm/checkout/express/PDPCheckoutInit.
 *
 * The route is anonymous and starts a checkout for the one product being viewed. It needs the form key of the page
 * both as the form_key query parameter and as the form_key cookie. Run with Magento's api-functional suite
 * (dev/tests/api-functional/phpunit_rest.xml); the module is installed under app/code or vendor and its Test/Api
 * directory is added to the suite.
 */
#[
    Config('payment/affirm_gateway/express_checkout/enable_express_checkout', '1'),
    Config('payment/affirm_gateway/express_checkout/enable_express_checkout_pdp', '1'),
    Config(
        'payment/affirm_gateway/express_checkout/shipping_and_total_callback_url',
        'https://example.com/affirm/express/shippingtotals'
    )
]
class ExpressProductCheckoutTest extends WebapiAbstract
{
    private const RESOURCE_PATH = '/V1/affirm/checkout/express/PDPCheckoutInit';
    private const FORM_KEY = 'AbCdEf0123456789';

    /**
     * @var DataFixtureStorage
     */
    private $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    #[DataFixture(ProductFixture::class, ['price' => 25], as: 'product')]
    public function testASimpleProductStartsAnExpressCheckout(): void
    {
        $product = $this->fixtures->get('product');

        $checkout = $this->init(['sku' => $product->getSku(), 'qty' => 1]);

        $this->assertCheckout(
            $this->expectedCheckout(
                'simple',
                [$this->expectedItem($product->getName(), $product->getSku(), 2500, 1)],
                2500
            ),
            $checkout,
            $product
        );
    }

    #[DataFixture(ProductFixture::class, ['price' => 25], as: 'product')]
    public function testTheCheckoutIsAJsonDocumentWithWhatAffirmNeeds(): void
    {
        $product = $this->fixtures->get('product');
        $sku = $product->getSku();

        $session = $this->postWithSession(['sku' => $sku, 'qty' => 1], null);

        $this->assertCheckout(
            $this->expectedCheckout('simple', [$this->expectedItem($product->getName(), $sku, 2500, 1)], 2500),
            $session['body'],
            $product
        );
    }

    #[DataFixture(ProductFixture::class, ['price' => 25], as: 'product')]
    public function testTheQuantityTheShopperChoseIsBought(): void
    {
        $product = $this->fixtures->get('product');

        $checkout = $this->init(['sku' => $product->getSku(), 'qty' => 3]);

        $this->assertCheckout(
            $this->expectedCheckout(
                'simple',
                [$this->expectedItem($product->getName(), $product->getSku(), 2500, 3)],
                7500
            ),
            $checkout,
            $product
        );
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testTheConfirmationUrlCarriesTheCartIdOfTheNewQuoteAndCancelGoesBackToTheProduct(): void
    {
        $product = $this->fixtures->get('product');

        $checkout = $this->init(['sku' => $product->getSku(), 'qty' => 1]);

        $confirm = $checkout['merchant_urls']['user_confirmation_url'];
        $this->assertStringContainsString('affirm/payment/confirm', $confirm);
        parse_str((string)parse_url($confirm, PHP_URL_QUERY), $query);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $query['express_cart_id'] ?? '');
        $this->assertStringContainsString(
            (string)$product->getUrlKey(),
            $checkout['merchant_urls']['user_cancel_url']
        );
    }

    #[
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(AttributeFixture::class, as: 'attribute'),
        DataFixture(
            ConfigurableProductFixture::class,
            ['_options' => ['$attribute$'], '_links' => ['$product$']],
            as: 'configurable'
        )
    ]
    public function testAConfigurableProductIsBoughtWithTheChosenOptionAndQuantity(): void
    {
        $configurable = $this->fixtures->get('configurable');
        $attribute = $this->fixtures->get('attribute');
        $child = $this->loadProduct($this->fixtures->get('product')->getSku());

        $checkout = $this->init([
            'sku' => $configurable->getSku(),
            'qty' => 2,
            'product_option' => ['extension_attributes' => ['configurable_item_options' => [[
                'option_id' => (int)$attribute->getAttributeId(),
                'option_value' => (int)$child->getData($attribute->getAttributeCode())
            ]]]]
        ]);

        // The item's name, sku and price come from the parent and the chosen child, so only what the chosen option
        // decides is spelled out
        $this->assertCheckout(
            $this->expectedCheckout(
                'configurable',
                [$this->expectedItem('*', '*', 0, 2)],
                0
            ),
            $checkout,
            $configurable,
            ['items.display_name', 'items.sku', 'items.unit_price', 'metadata.subtotal']
        );
    }

    #[
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(AttributeFixture::class, as: 'attribute'),
        DataFixture(
            ConfigurableProductFixture::class,
            ['_options' => ['$attribute$'], '_links' => ['$product$']],
            as: 'configurable'
        )
    ]
    public function testAConfigurableProductWithoutItsOptionIsRefused(): void
    {
        $configurable = $this->fixtures->get('configurable');

        $error = $this->initExpectingError(['sku' => $configurable->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[
        DataFixture(ProductFixture::class, ['price' => 100], as: 'product'),
        DataFixture(BundleSelectionFixture::class, ['sku' => '$product.sku$', 'price' => 100, 'price_type' => 0], 'link'),
        DataFixture(
            BundleOptionFixture::class,
            ['title' => 'Choice', 'type' => 'checkbox', 'required' => 1, 'product_links' => ['$link$']],
            'option'
        ),
        DataFixture(BundleProductFixture::class, ['price' => 90, '_options' => ['$option$']], as: 'bundle')
    ]
    public function testABundleIsBoughtWithTheChosenSelection(): void
    {
        $bundle = $this->loadProduct($this->fixtures->get('bundle')->getSku());
        $bundleOption = $bundle->getExtensionAttributes()->getBundleProductOptions()[0];
        $selection = $bundleOption->getProductLinks()[0];

        $checkout = $this->init([
            'sku' => $bundle->getSku(),
            'qty' => 2,
            'product_option' => ['extension_attributes' => ['bundle_options' => [[
                'option_id' => (int)$bundleOption->getOptionId(),
                'option_qty' => 1,
                'option_selections' => [(int)$selection->getId()]
            ]]]]
        ]);

        $this->assertCheckout(
            $this->expectedCheckout(
                'bundle',
                [$this->expectedItem($bundle->getName(), $bundle->getSku(), 0, 2)],
                0
            ),
            $checkout,
            $bundle,
            ['items.unit_price', 'metadata.subtotal']
        );
    }

    #[
        DataFixture(ProductFixture::class, ['price' => 100], as: 'product'),
        DataFixture(BundleSelectionFixture::class, ['sku' => '$product.sku$', 'price' => 100, 'price_type' => 0], 'link'),
        DataFixture(
            BundleOptionFixture::class,
            ['title' => 'Choice', 'type' => 'checkbox', 'required' => 1, 'product_links' => ['$link$']],
            'option'
        ),
        DataFixture(BundleProductFixture::class, ['price' => 90, '_options' => ['$option$']], as: 'bundle')
    ]
    public function testABundleWithoutItsSelectionsIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('bundle')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[
        DataFixture(
            ProductFixture::class,
            [
                'price' => 10,
                'options' => [[
                    'title' => 'Engraving',
                    'type' => 'field',
                    'sort_order' => 1,
                    'price' => 5,
                    'price_type' => 'fixed',
                    'sku' => 'engraving',
                    'max_characters' => 50,
                    'is_require' => true
                ]]
            ],
            as: 'product'
        )
    ]
    public function testACustomOptionIsCarriedToTheQuote(): void
    {
        $product = $this->loadProduct($this->fixtures->get('product')->getSku());
        $optionId = (int)$product->getOptions()[0]->getOptionId();

        $checkout = $this->init([
            'sku' => $product->getSku(),
            'qty' => 1,
            'product_option' => ['extension_attributes' => ['custom_options' => [
                ['option_id' => $optionId, 'option_value' => 'A.B.']
            ]]]
        ]);

        // The price of the option is part of the item
        $this->assertCheckout(
            $this->expectedCheckout(
                'simple',
                [$this->expectedItem($product->getName(), $product->getSku(), 1500, 1)],
                1500
            ),
            $checkout,
            $product
        );
    }

    #[
        DataFixture(
            ProductFixture::class,
            ['options' => [[
                'title' => 'Engraving',
                'type' => 'field',
                'sort_order' => 1,
                'price' => 5,
                'price_type' => 'fixed',
                'sku' => 'engraving',
                'max_characters' => 50,
                'is_require' => true
            ]]],
            as: 'product'
        )
    ]
    public function testARequiredCustomOptionLeftOutIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[
        Config('payment/affirm_gateway/express_checkout/enable_express_checkout_pdp', '0'),
        DataFixture(ProductFixture::class, as: 'product')
    ]
    public function testTheRouteAnswers404WhenTheProductPageButtonIsOff(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(404, $error['status']);
    }

    #[
        Config('payment/affirm_gateway/express_checkout/enable_express_checkout', '0'),
        DataFixture(ProductFixture::class, as: 'product')
    ]
    public function testTheRouteAnswers404WhenExpressCheckoutIsOff(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(404, $error['status']);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testACallWithoutAFormKeyIsRefused(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        $error = $this->initExpectingError(['sku' => $sku, 'qty' => 1], null, null);

        $this->assertSame(400, $error['status']);
        $this->assertStringContainsString('form key', $error['message']);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testAFormKeyWithoutTheMatchingCookieIsRefused(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        $noCookie = $this->initExpectingError(['sku' => $sku, 'qty' => 1], self::FORM_KEY, null);
        $otherCookie = $this->initExpectingError(['sku' => $sku, 'qty' => 1], self::FORM_KEY, 'SomethingElse12345');
        $emptyKey = $this->initExpectingError(['sku' => $sku, 'qty' => 1], '', '');

        $this->assertSame(400, $noCookie['status']);
        $this->assertSame(400, $otherCookie['status']);
        $this->assertSame(400, $emptyKey['status']);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testACookieWithoutTheFormKeyParameterIsRefused(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        $error = $this->initExpectingError(['sku' => $sku, 'qty' => 1], null, self::FORM_KEY);

        $this->assertSame(400, $error['status']);
    }

    public function testAnUnknownProductIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => 'there-is-no-such-sku', 'qty' => 1]);

        $this->assertSame(400, $error['status']);
        $this->assertStringContainsString('not available', $error['message']);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testAQuantityOfZeroOrLessIsRefused(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        foreach ([0, -2] as $qty) {
            $error = $this->initExpectingError(['sku' => $sku, 'qty' => $qty]);

            $this->assertSame(400, $error['status'], 'qty ' . $qty);
        }
    }

    #[
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(ProductStockFixture::class, ['prod_id' => '$product.id$', 'is_in_stock' => 0], 'stock')
    ]
    public function testAProductThatIsOutOfStockIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[DataFixture(ProductFixture::class, ['extension_attributes' => ['stock_item' => ['qty' => 2]]], as: 'product')]
    public function testMoreThanThereIsInStockIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 5]);

        $this->assertSame(400, $error['status']);
    }

    #[DataFixture(ProductFixture::class, ['status' => 2], as: 'product')]
    public function testADisabledProductIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[DataFixture(ProductFixture::class, ['visibility' => 1], as: 'product')]
    public function testAProductNotVisibleInTheCatalogIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[DataFixture(ProductFixture::class, ['type_id' => 'virtual'], as: 'product')]
    public function testAProductTypeTheButtonDoesNotSupportIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[
        DataFixture(
            ProductFixture::class,
            ['options' => [[
                'title' => 'Date',
                'type' => 'date',
                'sort_order' => 1,
                'price' => 0,
                'price_type' => 'fixed',
                'sku' => 'date',
                'is_require' => false
            ]]],
            as: 'product'
        )
    ]
    public function testAProductWithADateOptionIsRefused(): void
    {
        $error = $this->initExpectingError(['sku' => $this->fixtures->get('product')->getSku(), 'qty' => 1]);

        $this->assertSame(400, $error['status']);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testTheSameChoiceInTheSameSessionKeepsItsQuote(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        $first = $this->postWithSession(['sku' => $sku, 'qty' => 1], null);
        $second = $this->postWithSession(['sku' => $sku, 'qty' => 1], $first['session']);
        $third = $this->postWithSession(['sku' => $sku, 'qty' => 2], $first['session']);

        $this->assertNotEmpty($first['session'], 'The route should start a session for the shopper');
        $this->assertSame($first['body']['order_increment_id'], $second['body']['order_increment_id']);
        $this->assertSame(
            $this->cartId($first['body']),
            $this->cartId($second['body'])
        );
        // Another quantity is another purchase
        $this->assertNotSame($first['body']['order_increment_id'], $third['body']['order_increment_id']);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testEachSessionGetsAQuoteOfItsOwn(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        $first = $this->postWithSession(['sku' => $sku, 'qty' => 1], null);
        $second = $this->postWithSession(['sku' => $sku, 'qty' => 1], null);

        $this->assertNotSame($first['body']['order_increment_id'], $second['body']['order_increment_id']);
        $this->assertNotSame($this->cartId($first['body']), $this->cartId($second['body']));
    }

    /**
     * The whole checkout the route should answer with. Values that differ on every call or between installs are
     * given as placeholders and masked in the answer by assertCheckout(): the order id, the URLs, the platform
     * versions and the empty guest addresses ('*').
     *
     * @param string $productType
     * @param array $items
     * @param int $subtotal In cents
     * @return array
     */
    private function expectedCheckout(string $productType, array $items, int $subtotal): array
    {
        $name = ['full_name' => '*', 'first' => '*', 'last' => '*'];
        $address = ['line' => '*', 'city' => '*', 'state' => '*', 'postcode' => '*', 'country' => '*'];

        return [
            'order_increment_id' => '<order id>',
            'product_types' => [$productType],
            'currency' => 'USD',
            'address' => [
                'shipping' => ['name' => $name, 'address' => $address],
                'billing' => ['name' => $name, 'address' => $address]
            ],
            'metadata' => [
                'platform_type' => '*',
                'platform_version' => '*',
                'platform_affirm' => '*',
                'mode' => 'modal',
                'subtotal' => $subtotal
            ],
            'express_checkout' => true,
            'items' => $items,
            'merchant_urls' => [
                'user_confirmation_url' => '<confirmation url>',
                'user_cancel_url' => '<product url>'
            ]
        ];
    }

    /**
     * @param string $name
     * @param string $sku
     * @param int $unitPrice In cents
     * @param int $qty
     * @return array
     */
    private function expectedItem(string $name, string $sku, int $unitPrice, int $qty): array
    {
        return [
            'display_name' => $name,
            'sku' => $sku,
            'unit_price' => $unitPrice,
            'qty' => $qty,
            'item_image_url' => '<image url>',
            'item_url' => '<item url>'
        ];
    }

    /**
     * Compare the whole checkout with the expected one, after masking what cannot be known up front.
     *
     * @param array $expected From expectedCheckout()
     * @param array $checkout The decoded answer
     * @param \Magento\Catalog\Api\Data\ProductInterface $product The product the page is on
     * @param string[] $unknown Paths ('items.sku', 'metadata.subtotal') whose value the product type decides and
     *                          that are therefore not compared
     */
    private function assertCheckout(array $expected, array $checkout, $product, array $unknown = []): void
    {
        $this->assertNotEmpty($checkout['order_increment_id'] ?? null, 'The checkout needs an order id');
        $checkout['order_increment_id'] = '<order id>';

        $confirm = (string)($checkout['merchant_urls']['user_confirmation_url'] ?? '');
        $this->assertMatchesRegularExpression('#/affirm/payment/confirm/?\?express_cart_id=[a-f0-9]{32}$#', $confirm);
        $checkout['merchant_urls']['user_confirmation_url'] = '<confirmation url>';
        $this->assertStringContainsString(
            (string)$this->loadProduct($product->getSku())->getUrlKey(),
            (string)($checkout['merchant_urls']['user_cancel_url'] ?? ''),
            'Cancel should go back to the product'
        );
        $checkout['merchant_urls']['user_cancel_url'] = '<product url>';

        foreach (['platform_type', 'platform_version', 'platform_affirm'] as $key) {
            $this->assertArrayHasKey($key, $checkout['metadata']);
            $checkout['metadata'][$key] = '*';
        }
        foreach (['shipping', 'billing'] as $kind) {
            array_walk_recursive($checkout['address'][$kind], static function (&$value) {
                $value = '*';
            });
        }
        foreach ($checkout['items'] as &$item) {
            $item['item_image_url'] = '<image url>';
            $item['item_url'] = '<item url>';
        }
        unset($item);

        foreach ($unknown as $path) {
            if ($path === 'metadata.subtotal') {
                $checkout['metadata']['subtotal'] = $expected['metadata']['subtotal'];
                continue;
            }
            $field = substr($path, strlen('items.'));
            foreach ($checkout['items'] as $i => $item) {
                $this->assertArrayHasKey($field, $item);
                $checkout['items'][$i][$field] = $expected['items'][$i][$field];
            }
        }

        $this->assertEquals($expected, $checkout);
    }

    /**
     * Call the route as the page does and give back the checkout.
     *
     * @param array $cartItem
     * @return array
     */
    private function init(array $cartItem): array
    {
        $response = $this->_webApiCall($this->serviceInfo(self::FORM_KEY, self::FORM_KEY), ['cartItem' => $cartItem]);

        // The route hands back the checkout as a JSON string, which REST wraps in JSON once more
        return is_string($response) ? $this->decode($response) : $response;
    }

    /**
     * Decode a JSON body, failing the test when it is not valid JSON.
     *
     * @param string $json
     * @return array
     */
    private function decode(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->fail('The body is not valid JSON (' . $e->getMessage() . '): ' . $json);
        }
        $this->assertIsArray($decoded, 'The body should be a JSON object: ' . $json);

        return $decoded;
    }

    /**
     * Call the route with the form key query parameter and cookie of choice (null leaves it out) and give back the
     * HTTP status and message of the error.
     *
     * @param array $cartItem
     * @param string|null $formKey
     * @param string|null $cookie
     * @return array
     */
    private function initExpectingError(
        array $cartItem,
        ?string $formKey = self::FORM_KEY,
        ?string $cookie = self::FORM_KEY
    ): array {
        try {
            $this->_webApiCall($this->serviceInfo($formKey, $cookie), ['cartItem' => $cartItem]);
        } catch (\Exception $e) {
            // Magento answers an error with a JSON body: {"message": "..."}
            $body = $this->decode($e->getMessage());

            return ['status' => (int)$e->getCode(), 'message' => (string)($body['message'] ?? '')];
        }
        $this->fail('The route should have refused the call');
    }

    /**
     * @param string|null $formKey
     * @param string|null $cookie
     * @return array
     */
    private function serviceInfo(?string $formKey, ?string $cookie): array
    {
        $headers = $cookie === null ? [] : ['Cookie: form_key=' . $cookie];

        return ['rest' => [
            'resourcePath' => self::RESOURCE_PATH . ($formKey === null ? '' : '?form_key=' . urlencode($formKey)),
            'httpMethod' => Request::HTTP_METHOD_POST,
            'headers' => $headers
        ]];
    }

    /**
     * Call the route keeping the shopper's session cookie between calls, which the quote reuse hangs on.
     *
     * @param array $cartItem
     * @param string|null $session The session cookie of an earlier call
     * @return array The decoded checkout and the session cookie to send next
     */
    private function postWithSession(array $cartItem, ?string $session): array
    {
        $url = rtrim(TESTS_BASE_URL, '/') . '/rest/default' . self::RESOURCE_PATH
            . '?form_key=' . urlencode(self::FORM_KEY);
        $cookie = 'form_key=' . self::FORM_KEY . ($session ? '; ' . $session : '');
        $response = (new CurlClient())->postWithFullResponse(
            $url,
            json_encode(['cartItem' => $cartItem]),
            ['Accept: application/json', 'Content-Type: application/json', 'Cookie: ' . $cookie]
        );

        $newSession = null;
        if (preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/mi', $response['header'], $match)) {
            $newSession = $match[1];
        }
        // A JSON string holding the checkout's JSON
        $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsString($body, 'The route should answer with the checkout as a JSON string');

        return ['body' => $this->decode($body), 'session' => $newSession ?? $session];
    }

    /**
     * @param array $checkout
     * @return string
     */
    private function cartId(array $checkout): string
    {
        parse_str((string)parse_url($checkout['merchant_urls']['user_confirmation_url'], PHP_URL_QUERY), $query);

        return (string)$query['express_cart_id'];
    }

    /**
     * @param string $sku
     * @return \Magento\Catalog\Api\Data\ProductInterface
     */
    private function loadProduct(string $sku)
    {
        return Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class)->get($sku, false, null, true);
    }
}

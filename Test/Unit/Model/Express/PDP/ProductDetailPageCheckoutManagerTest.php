<?php
namespace Astound\Affirm\Test\Unit\Model\Express\PDP;

use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Express\PDP\ProductDetailPageCheckoutManager;
use Astound\Affirm\Model\Express\PDP\ProductSupport;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Api\GuestCartManagementInterface;
use Magento\Quote\Api\GuestCartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item\CartItemOptionsProcessor;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductDetailPageCheckoutManagerTest extends TestCase
{
    /** @var Quote|\PHPUnit\Framework\MockObject\MockObject */
    private $quote;

    /** @var AffirmCheckoutManager|\PHPUnit\Framework\MockObject\MockObject */
    private $checkoutManager;

    /** @var GuestCartManagementInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $guestCartManagement;

    /** @var CartRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $cartRepository;

    /** @var UrlInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $urlBuilder;

    /** @var CartItemOptionsProcessor|\PHPUnit\Framework\MockObject\MockObject */
    private $optionsProcessor;

    /** @var array|null What the shopper's session holds for the product page quote */
    private $sessionData;

    /** @var GuestCartRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $guestCartRepository;

    /** @var Logger|\PHPUnit\Framework\MockObject\MockObject */
    private $logger;

    /** @var int The customer group of the shopper's session */
    private $groupId = 2;

    /**
     * The item as the cart API takes it
     */
    private function item(float $qty = 2.0, string $sku = 'widget'): CartItemInterface
    {
        $item = $this->createMock(CartItemInterface::class);
        $item->method('getSku')->willReturn($sku);
        $item->method('getQty')->willReturn($qty);
        return $item;
    }

    private function product(array $websiteIds = [1]): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getWebsiteIds')->willReturn($websiteIds);
        $product->method('getTypeId')->willReturn('configurable');
        $product->method('getProductUrl')->willReturn('https://shop.example.com/widget.html');
        return $product;
    }

    private function manager(
        bool $active = true,
        ?Product $product = null,
        bool $supported = true,
        bool $productExists = true,
        ?string $cookieFormKey = 'abc123',
        ?string $sentFormKey = 'abc123',
        ?string $origin = null,
        ?string $referer = null
    ): ProductDetailPageCheckoutManager {
        $config = $this->createMock(Config::class);
        $config->method('isExpressCheckoutPdpActive')->willReturn($active);

        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        if ($productExists) {
            $productRepository->method('get')->willReturn($product ?: $this->product());
        } else {
            $productRepository->method('get')->willThrowException(new NoSuchEntityException());
        }

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->quote = $this->createMock(Quote::class);
        $this->quote->method('getId')->willReturn(77);
        $this->guestCartManagement = $this->createMock(GuestCartManagementInterface::class);
        $this->guestCartManagement->method('createEmptyCart')->willReturn('maskedcartid');
        $this->sessionData = null;
        $guestCartRepository = $this->guestCartRepository = $this->createMock(GuestCartRepositoryInterface::class);
        $guestCartRepository->method('get')->with('maskedcartid')->willReturn($this->quote);

        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->checkoutManager = $this->createMock(AffirmCheckoutManager::class);

        $support = $this->createMock(ProductSupport::class);
        $support->method('isSupported')->willReturn($supported);
        // The session keeps the product page quote under a magic getter and setter, which only __call answers
        $customerSession = $this->getMockBuilder(CustomerSession::class)->disableOriginalConstructor()
            ->onlyMethods(['getCustomerGroupId', '__call'])->getMock();
        $this->groupId = 2;
        $customerSession->method('getCustomerGroupId')->willReturnCallback(fn() => $this->groupId);
        $customerSession->method('__call')->willReturnCallback(
            function ($method, $args) use ($customerSession) {
                if ($method === 'getAffirmExpressPdpQuote') {
                    return $this->sessionData;
                }
                if ($method === 'setAffirmExpressPdpQuote') {
                    $this->sessionData = $args[0];
                    return $customerSession;
                }
                $this->fail('Unexpected session call ' . $method);
            }
        );
        $cookieManager = $this->createMock(CookieManagerInterface::class);
        $cookieManager->method('getCookie')->with('form_key')->willReturn($cookieFormKey);
        $request = $this->createMock(Request::class);
        $request->method('getParam')->with('form_key')->willReturn($sentFormKey);
        $request->method('getHeader')->willReturnCallback(
            fn($name) => ['Origin' => $origin, 'Referer' => $referer][$name] ?? false
        );
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->urlBuilder->method('getBaseUrl')->willReturn('https://shop.example.com/');
        $this->optionsProcessor = $this->createMock(CartItemOptionsProcessor::class);

        return new ProductDetailPageCheckoutManager(
            $config,
            $productRepository,
            $storeManager,
            $this->guestCartManagement,
            $guestCartRepository,
            $this->cartRepository,
            $this->checkoutManager,
            $support,
            $customerSession,
            $this->urlBuilder,
            $this->optionsProcessor,
            $cookieManager,
            $request,
            $this->logger = $this->createMock(Logger::class)
        );
    }

    public function testRefusesWhenTheButtonIsOffWithoutCreatingAQuote(): void
    {
        $manager = $this->manager(false);
        $this->cartRepository->expects($this->never())->method('save');
        $this->logger->expects($this->once())->method('warning')->with($this->stringContains('disabled'));

        // Magento answers a NoSuchEntityException with a 404
        $this->expectException(NoSuchEntityException::class);
        $manager->initProductCheckout($this->item());
    }

    /**
     * @return array
     */
    public static function badFormKeys(): array
    {
        return [
            'nothing sent' => ['abc123', null],
            'empty' => ['abc123', ''],
            'another key' => ['abc123', 'zzz999'],
            'no cookie' => [null, 'abc123'],
        ];
    }

    #[DataProvider('badFormKeys')]
    public function testRefusesACallWithoutTheFormKeyOfTheBrowser(?string $cookie, ?string $sent): void
    {
        $manager = $this->manager(true, null, true, true, $cookie, $sent);
        $this->guestCartManagement->expects($this->never())->method('createEmptyCart');
        $this->cartRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
        $manager->initProductCheckout($this->item());
    }

    public function testRefusesACallFromAnotherSite(): void
    {
        $manager = $this->manager(true, null, true, true, 'abc123', 'abc123', 'https://evil.example.org');
        $this->cartRepository->expects($this->never())->method('save');
        $this->logger->expects($this->once())->method('warning')->with($this->stringContains('another site'));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Invalid request');
        $manager->initProductCheckout($this->item());
    }

    public function testRefusesAnotherSiteNamedOnlyByTheReferer(): void
    {
        $manager = $this->manager(
            true, null, true, true, 'abc123', 'abc123', null, 'https://evil.example.org/page'
        );

        $this->expectException(LocalizedException::class);
        $manager->initProductCheckout($this->item());
    }

    public static function sameSiteSources(): array
    {
        return [
            'origin' => ['https://shop.example.com', null],
            'origin in other case' => ['https://SHOP.example.com', null],
            'referer only' => [null, 'https://shop.example.com/product.html'],
            'neither header' => [null, null],
        ];
    }

    #[DataProvider('sameSiteSources')]
    public function testAcceptsACallFromTheStoreItself(?string $origin, ?string $referer): void
    {
        $manager = $this->manager(true, null, true, true, 'abc123', 'abc123', $origin, $referer);
        $this->optionsProcessor->method('getBuyRequest')->willReturn(new DataObject(['qty' => 2.0]));
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));

        $this->assertNotEmpty(json_decode($manager->initProductCheckout($this->item()), true)['merchant_urls']);
    }

    public function testTheSameItemFromTheSameSessionReusesItsQuote(): void
    {
        $manager = $this->manager();
        $this->optionsProcessor->method('getBuyRequest')->willReturn(new DataObject(['qty' => 2.0]));
        $this->quote->method('getIsActive')->willReturn(true);
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));
        $this->guestCartManagement->expects($this->once())->method('createEmptyCart');

        $manager->initProductCheckout($this->item());
        $result = json_decode($manager->initProductCheckout($this->item()), true);

        $this->assertNotEmpty($result['merchant_urls']);
    }

    public function testADifferentQuantityGetsAQuoteOfItsOwn(): void
    {
        $manager = $this->manager();
        $this->optionsProcessor->method('getBuyRequest')->willReturnCallback(function ($type, $item) {
            return new DataObject(['qty' => $item->getQty()]);
        });
        $this->quote->method('getIsActive')->willReturn(true);
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));
        $this->guestCartManagement->expects($this->exactly(2))->method('createEmptyCart');

        $manager->initProductCheckout($this->item(1.0));
        $manager->initProductCheckout($this->item(2.0));
    }

    public function testALoginBetweenTwoCallsGetsAQuoteForTheNewGroup(): void
    {
        $manager = $this->manager();
        $this->optionsProcessor->method('getBuyRequest')->willReturn(new DataObject(['qty' => 2.0]));
        $this->quote->method('getIsActive')->willReturn(true);
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));
        $groups = [];
        $this->quote->method('setData')->willReturnCallback(function ($key, $value) use (&$groups) {
            if ($key === 'customer_group_id') {
                $groups[] = $value;
            }
            return $this->quote;
        });
        // A guest's quote, the same choice as a logged in shopper (group 1), and again as that shopper (reused)
        $this->guestCartManagement->expects($this->exactly(2))->method('createEmptyCart');

        $this->groupId = 0;
        $manager->initProductCheckout($this->item());
        $this->groupId = 1;
        $manager->initProductCheckout($this->item());
        $manager->initProductCheckout($this->item());

        $this->assertSame([0, 1], $groups);
    }

    public function testADifferentSizeOrColourGetsAQuoteOfItsOwn(): void
    {
        $manager = $this->manager();
        $chosen = [93 => 50, 142 => 167];
        $this->optionsProcessor->method('getBuyRequest')->willReturnCallback(function () use (&$chosen) {
            return new DataObject(['qty' => 2.0, 'super_attribute' => $chosen]);
        });
        $this->quote->method('getIsActive')->willReturn(true);
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));
        // One quote per choice: the first colour, a second colour, and the first colour again
        $this->guestCartManagement->expects($this->exactly(3))->method('createEmptyCart');

        $manager->initProductCheckout($this->item());
        $chosen = [93 => 51, 142 => 167];
        $manager->initProductCheckout($this->item());
        $chosen = [93 => 50, 142 => 167];
        $manager->initProductCheckout($this->item());
    }

    public function testAQuoteThatIsNoLongerActiveIsNotReused(): void
    {
        $manager = $this->manager();
        $this->optionsProcessor->method('getBuyRequest')->willReturn(new DataObject(['qty' => 2.0]));
        $this->quote->method('getIsActive')->willReturn(false);
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));
        $this->guestCartManagement->expects($this->exactly(2))->method('createEmptyCart');

        $manager->initProductCheckout($this->item());
        $manager->initProductCheckout($this->item());
    }

    public function testRefusesAProductThatDoesNotExist(): void
    {
        $manager = $this->manager(true, null, true, false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('not available');
        $manager->initProductCheckout($this->item());
    }

    public function testRefusesAProductTheButtonCannotBuy(): void
    {
        $manager = $this->manager(true, null, false);
        $this->cartRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('cannot be bought');
        $manager->initProductCheckout($this->item());
    }

    public function testRefusesAProductOfAnotherWebsite(): void
    {
        $manager = $this->manager(true, $this->product([2]));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('cannot be bought');
        $manager->initProductCheckout($this->item());
    }

    public function testRefusesAQuantityThatIsNotPositive(): void
    {
        $manager = $this->manager();
        $this->quote->expects($this->never())->method('addProduct');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('quantity');
        $manager->initProductCheckout($this->item(0.0));
    }

    public function testPassesTheQuoteTextBackWhenTheProductCannotBeAdded(): void
    {
        $manager = $this->manager();
        $this->quote->method('addProduct')->willReturn('The requested qty is not available');
        $this->cartRepository->expects($this->never())->method('save');
        $this->checkoutManager->expects($this->never())->method('initCheckoutForQuote');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(
            'The product widget could not be added to the Affirm Express Checkout: The requested qty is not available'
        );
        $manager->initProductCheckout($this->item());
    }

    public function testBuysOnlyTheItemsQuantityAndOptionsInAQuoteOfItsOwn(): void
    {
        $manager = $this->manager();
        $item = $this->item();
        // The options come from the cart item the way the cart API converts them
        $this->optionsProcessor->expects($this->once())->method('getBuyRequest')
            ->with('configurable', $item)
            ->willReturn(new DataObject([
                'qty' => 2.0,
                'super_attribute' => ['93' => '52'],
                'options' => ['4' => 'Gift']
            ]));
        $this->quote->expects($this->once())->method('addProduct')->with(
            $this->isInstanceOf(Product::class),
            $this->callback(function (DataObject $request) {
                return $request->getData() === [
                    'qty' => 2.0,
                    'super_attribute' => ['93' => '52'],
                    'options' => ['4' => 'Gift']
                ];
            })
        )->willReturn(new \stdClass());
        $this->quote->expects($this->once())->method('setData')->with('customer_group_id', 2)->willReturnSelf();
        $this->cartRepository->expects($this->once())->method('save')->with($this->quote);
        $this->checkoutManager->expects($this->once())->method('initCheckoutForQuote')
            ->with($this->quote, true)
            ->willReturn(json_encode(['express_checkout' => true, 'order_increment_id' => '000000017']));
        $this->urlBuilder->expects($this->once())->method('getUrl')->with(
            'affirm/payment/confirm',
            ['_secure' => true, '_query' => ['express_cart_id' => 'maskedcartid']]
        )->willReturn('https://shop.example.com/affirm/payment/confirm?express_cart_id=maskedcartid');

        $result = json_decode($manager->initProductCheckout($item), true);

        $this->assertSame('000000017', $result['order_increment_id']);
        $this->assertSame(
            [
                'user_confirmation_url' => 'https://shop.example.com/affirm/payment/confirm?express_cart_id=maskedcartid',
                'user_cancel_url' => 'https://shop.example.com/widget.html'
            ],
            $result['merchant_urls']
        );
    }

    public function testAProductWithoutOptionsIsBoughtWithTheItemsQuantity(): void
    {
        $manager = $this->manager();
        // The converter gives back the quantity alone when the item has no options
        $this->optionsProcessor->method('getBuyRequest')->willReturn(3.0);
        $this->quote->expects($this->once())->method('addProduct')->with(
            $this->isInstanceOf(Product::class),
            $this->callback(fn(DataObject $request) => $request->getData() === ['qty' => 3.0])
        )->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));

        $manager->initProductCheckout($this->item(3.0));
    }

    public function testTheItemsQuantityIsKeptWhenTheOptionsComeBackWithoutIt(): void
    {
        $manager = $this->manager();
        $this->optionsProcessor->method('getBuyRequest')
            ->willReturn(new DataObject(['super_attribute' => [93 => 52]]));
        $this->quote->expects($this->once())->method('addProduct')->with(
            $this->isInstanceOf(Product::class),
            $this->callback(
                fn(DataObject $request) => $request->getData() === ['super_attribute' => [93 => 52], 'qty' => 3.0]
            )
        )->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')
            ->willReturn(json_encode(['express_checkout' => true]));

        $manager->initProductCheckout($this->item(3.0));
    }

    public function testRefusesAnItemWithoutASku(): void
    {
        $manager = $this->manager(true, null, true, false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('not available');
        $manager->initProductCheckout($this->item(1.0, ''));
    }

    public function testRefusesWhenCheckoutCameBackWithoutTheExpressObject(): void
    {
        $manager = $this->manager();
        $this->quote->method('addProduct')->willReturn(new \stdClass());
        $this->checkoutManager->method('initCheckoutForQuote')->willReturn(json_encode(['currency' => 'USD']));
        $this->logger->expects($this->once())->method('error');

        $this->expectException(LocalizedException::class);
        $manager->initProductCheckout($this->item());
    }
}

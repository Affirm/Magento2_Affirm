<?php
namespace Astound\Affirm\Test\Unit\Model\Express\PDP;

use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Express\PDP\ProductDetailPageCheckoutManager;
use Astound\Affirm\Model\Express\PDP\ProductQuoteSigner;
use Astound\Affirm\Model\Express\PDP\ProductSupport;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item\CartItemOptionsProcessor;
use Magento\Quote\Model\QuoteFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ProductDetailPageCheckoutManagerTest extends TestCase
{
    /** @var Quote|\PHPUnit\Framework\MockObject\MockObject */
    private $quote;

    /** @var AffirmCheckoutManager|\PHPUnit\Framework\MockObject\MockObject */
    private $checkoutManager;

    /** @var CartRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $cartRepository;

    /** @var UrlInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $urlBuilder;

    /** @var CartItemOptionsProcessor|\PHPUnit\Framework\MockObject\MockObject */
    private $optionsProcessor;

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
        bool $productExists = true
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
        $quoteFactory = $this->createMock(QuoteFactory::class);
        $quoteFactory->method('create')->willReturn($this->quote);

        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->checkoutManager = $this->createMock(AffirmCheckoutManager::class);

        $support = $this->createMock(ProductSupport::class);
        $support->method('isSupported')->willReturn($supported);
        $signer = $this->createMock(ProductQuoteSigner::class);
        $signer->method('sign')->willReturn('sig77');
        $customerSession = $this->createMock(CustomerSession::class);
        $customerSession->method('getCustomerGroupId')->willReturn(2);
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->optionsProcessor = $this->createMock(CartItemOptionsProcessor::class);

        return new ProductDetailPageCheckoutManager(
            $config,
            $productRepository,
            $storeManager,
            $quoteFactory,
            $this->cartRepository,
            $this->checkoutManager,
            $support,
            $signer,
            $customerSession,
            $this->urlBuilder,
            $this->optionsProcessor
        );
    }

    public function testRefusesWhenTheButtonIsOffWithoutCreatingAQuote(): void
    {
        $manager = $this->manager(false);
        $this->cartRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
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
        $this->expectExceptionMessage('The requested qty is not available');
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
        $this->quote->expects($this->once())->method('setStoreId')->with(1);
        // Totals are collected per address: without these the quote's subtotal is 0
        $this->quote->expects($this->once())->method('getBillingAddress');
        $this->quote->expects($this->once())->method('getShippingAddress');
        $dataSet = [];
        $this->quote->method('setData')->willReturnCallback(function ($key, $value) use (&$dataSet) {
            $dataSet[$key] = $value;
            return $this->quote;
        });
        $this->cartRepository->expects($this->once())->method('save')->with($this->quote);
        $this->checkoutManager->expects($this->once())->method('initCheckoutForQuote')
            ->with($this->quote, true)
            ->willReturn(json_encode(['express_checkout' => true, 'order_increment_id' => '000000017']));
        $this->urlBuilder->expects($this->once())->method('getUrl')->with(
            'affirm/payment/confirm',
            ['_secure' => true, '_query' => ['express_quote_id' => 77, 'express_quote_sig' => 'sig77']]
        )->willReturn('https://shop.example.com/affirm/payment/confirm?express_quote_id=77');

        $result = json_decode($manager->initProductCheckout($item), true);

        // The quote is not the shopper's: a guest quote with the shopper's group so prices match the page
        $this->assertSame(['customer_group_id' => 2, 'customer_is_guest' => 1, 'is_active' => 1], $dataSet);
        $this->assertSame('000000017', $result['order_increment_id']);
        $this->assertSame(
            [
                'user_confirmation_url' => 'https://shop.example.com/affirm/payment/confirm?express_quote_id=77',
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

        $this->expectException(LocalizedException::class);
        $manager->initProductCheckout($this->item());
    }
}

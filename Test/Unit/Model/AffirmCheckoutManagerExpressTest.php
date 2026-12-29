<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Gateway\Helper\Util;
use Astound\Affirm\Helper\FinancingProgram;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Ui\ConfigProvider;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\Region;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Math\Random;
use Magento\Framework\Module\ResourceInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\TestCase;

class AffirmCheckoutManagerExpressTest extends TestCase
{
    private const METADATA = ['platform_type' => 'Magento 2', 'mode' => 'modal'];

    /**
     * @param Item[] $quoteItems
     */
    private function applyExpressPayload(
        bool $express,
        bool $active,
        float $subtotal = 0.0,
        array $quoteItems = []
    ): array {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn($active);

        $quote = $this->createMock(Quote::class);
        $quote->method('getAllVisibleItems')->willReturn($quoteItems);
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($quote);
        $imageHelper = $this->createMock(ImageHelper::class);
        $imageHelper->method('init')->willReturnSelf();
        $imageHelper->method('getUrl')->willReturn('https://shop.example.com/thumb.jpg');

        $manager = new AffirmCheckoutManager(
            $session,
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ResourceInterface::class),
            $this->createMock(ObjectManagerInterface::class),
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class),
            $imageHelper,
            $this->createMock(UrlInterface::class),
            $this->createMock(ConfigProvider::class)
        );

        $method = new \ReflectionMethod($manager, 'applyExpressPayload');
        return $method->invokeArgs($manager, [
            'response' => ['currency' => 'USD', 'metadata' => self::METADATA],
            'express' => $express,
            'baseSubtotalWithDiscount' => $subtotal,
            'util' => new Util(new Random()),
        ]);
    }

    public function testExpressAddsFlagAndSubtotalAndKeepsExistingMetadata(): void
    {
        $response = $this->applyExpressPayload(true, true, 123.45);

        $this->assertTrue($response['express_checkout']);
        $this->assertSame(12345, $response['metadata']['subtotal']);
        $this->assertSame('Magento 2', $response['metadata']['platform_type']);
        $this->assertSame('modal', $response['metadata']['mode']);
        $this->assertSame('USD', $response['currency']);
    }

    public function testStandardFlowLeavesResponseUntouchedWhenExpressNotRequested(): void
    {
        $response = $this->applyExpressPayload(false, true, 50.0);

        $this->assertSame(['currency' => 'USD', 'metadata' => self::METADATA], $response);
    }

    public function testExpressRequestedButConfigInactiveLeavesResponseUntouched(): void
    {
        $response = $this->applyExpressPayload(true, false, 50.0);

        $this->assertSame(['currency' => 'USD', 'metadata' => self::METADATA], $response);
    }

    private function quoteItem(string $name, string $sku, float $price, float $qty, string $url): Item
    {
        $product = $this->createMock(Product::class);
        $product->method('getProductUrl')->willReturn($url);
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getProduct'])
            ->getMock();
        $item->method('getProduct')->willReturn($product);
        $item->setData(['name' => $name, 'sku' => $sku, 'price' => $price, 'qty' => $qty]);
        return $item;
    }

    public function testExpressSendsEveryVisibleQuoteItem(): void
    {
        $items = [];
        foreach (range(1, 12) as $i) {
            $items[] = $this->quoteItem("Item $i", "sku-$i", 10.5 + $i, 2, "https://shop.example.com/item-$i.html");
        }

        $response = $this->applyExpressPayload(true, true, 0.0, $items);

        $this->assertCount(12, $response['items']);
        $this->assertEquals(
            [
                'display_name' => 'Item 1',
                'sku' => 'sku-1',
                'unit_price' => 1150,
                'qty' => 2.0,
                'item_image_url' => 'https://shop.example.com/thumb.jpg',
                'item_url' => 'https://shop.example.com/item-1.html',
            ],
            $response['items'][0]
        );
        $this->assertSame('sku-12', $response['items'][11]['sku']);
    }

    public function testStandardFlowSendsNoItems(): void
    {
        $response = $this->applyExpressPayload(
            false,
            true,
            0.0,
            [$this->quoteItem('Item', 'sku', 10.0, 1, 'https://shop.example.com/item.html')]
        );

        $this->assertArrayNotHasKey('items', $response);
    }

    /**
     * Run initCheckout() on a quote whose payment method answers the country check with $countryAllowed.
     *
     * @return string The JSON payload
     * @throws LocalizedException When the billing country is rejected
     */
    private function initCheckout(bool $express, bool $countryAllowed): string
    {
        $method = $this->createMock(MethodInterface::class);
        $method->method('canUseForCountry')->willReturn($countryAllowed);
        $method->expects($express ? $this->never() : $this->once())->method('canUseForCountry');
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethodInstance')->willReturn($method);

        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn($this->createMock(Address::class));
        $quote->method('getBillingAddress')->willReturn($this->createMock(Address::class));
        $quote->method('getPayment')->willReturn($payment);
        $quote->method('getAllVisibleItems')->willReturn([]);
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($quote);

        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn(true);
        $affirmConfig->method('getCurrency')->willReturn('USD');

        $manager = new AffirmCheckoutManager(
            $session,
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ResourceInterface::class),
            $this->createMock(ObjectManagerInterface::class),
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class),
            $this->createMock(ImageHelper::class),
            $this->createMock(UrlInterface::class),
            $this->createMock(ConfigProvider::class)
        );

        return $manager->initCheckout($express);
    }

    public function testExpressInitSkipsTheBillingCountryCheck(): void
    {
        // The country check would reject this, but Express has no billing address yet, so it is never made
        $response = $this->initCheckout(true, false);

        $this->assertTrue(json_decode($response, true)['express_checkout']);
    }

    public function testStandardInitStillRejectsADisallowedBillingCountry(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Your billing country isn\'t allowed by Affirm.');

        $this->initCheckout(false, false);
    }

    public function testStandardInitWithAnAllowedBillingCountryReturnsThePayload(): void
    {
        $response = $this->initCheckout(false, true);

        $payload = json_decode($response, true);
        $this->assertArrayNotHasKey('express_checkout', $payload);
        $this->assertSame('USD', $payload['currency']);
    }

    /**
     * Build a manager on an Adobe Commerce store whose gift wrap manager reports one wrapped item, with the checkout
     * session holding $sessionQuote.
     */
    private function enterpriseManager(Quote $sessionQuote): AffirmCheckoutManager
    {
        $giftWrap = $this->createMock(\Astound\Affirm\Api\GiftWrapManagerInterface::class);
        $giftWrap->method('getWrapItems')->willReturn([['sku' => 'wrap']]);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn($giftWrap);
        $metadata = $this->createMock(ProductMetadataInterface::class);
        $metadata->method('getEdition')->willReturn('Enterprise');
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($sessionQuote);
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn(true);
        $affirmConfig->method('getCurrency')->willReturn('USD');

        return new AffirmCheckoutManager(
            $session,
            $this->createMock(CartRepositoryInterface::class),
            $metadata,
            $this->createMock(ResourceInterface::class),
            $objectManager,
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class),
            $this->createMock(ImageHelper::class),
            $this->createMock(UrlInterface::class),
            $this->createMock(ConfigProvider::class)
        );
    }

    private function plainQuote(): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn($this->createMock(Address::class));
        $quote->method('getBillingAddress')->willReturn($this->createMock(Address::class));
        $quote->method('getAllVisibleItems')->willReturn([]);

        return $quote;
    }

    public function testTheShoppersCartGetsItsGiftWrapItems(): void
    {
        $payload = json_decode($this->enterpriseManager($this->plainQuote())->initCheckout(true), true);

        $this->assertSame([['sku' => 'wrap']], $payload['wrapped_items']);
    }

    public function testAnotherQuoteDoesNotGetTheShoppersCartGiftWrapItems(): void
    {
        // The gift wrap manager reads the checkout session's cart, which is not the quote being checked out here
        $manager = $this->enterpriseManager($this->plainQuote());

        $payload = json_decode($manager->initCheckoutForQuote($this->plainQuote()), true);

        $this->assertArrayNotHasKey('wrapped_items', $payload);
    }

    /**
     * A manager whose provider names quote 42 in the confirm URL, as it does for a guest in the redirect flow.
     */
    private function managerWithConfirmUrls(Quote $sessionQuote): AffirmCheckoutManager
    {
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($sessionQuote);
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn(true);
        $affirmConfig->method('getCurrency')->willReturn('USD');
        $provider = $this->createMock(ConfigProvider::class);
        $provider->expects($this->once())->method('getConfirmUrlParams')->with($sessionQuote)
            ->willReturn(['_secure' => true, '_query' => ['quote_id' => '42']]);
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            fn($route, $params) => 'https://shop.example.com/' . $route . '?' . http_build_query($params['_query'] ?? [])
        );

        return new AffirmCheckoutManager(
            $session,
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ResourceInterface::class),
            $this->createMock(ObjectManagerInterface::class),
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class),
            $this->createMock(ImageHelper::class),
            $urlBuilder,
            $provider
        );
    }

    public function testTheShoppersExpressClickBringsTheirOwnConfirmUrlWithTheQuote(): void
    {
        $payload = json_decode(
            $this->managerWithConfirmUrls($this->plainQuote())->initCheckout(true),
            true
        );

        $this->assertSame(
            'https://shop.example.com/affirm/payment/confirm?quote_id=42',
            $payload['merchant_urls']['user_confirmation_url']
        );
    }

    public function testTheStandardCheckoutLeavesTheConfirmUrlToTheCheckoutConfig(): void
    {
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('isExpressCheckoutActive')->willReturn(true);
        $affirmConfig->method('getCurrency')->willReturn('USD');
        $provider = $this->createMock(ConfigProvider::class);
        $provider->expects($this->never())->method('getConfirmUrlParams');
        $payment = $this->createMock(Payment::class);
        $method = $this->createMock(MethodInterface::class);
        $method->method('canUseForCountry')->willReturn(true);
        $payment->method('getMethodInstance')->willReturn($method);
        $quote = $this->plainQuote();
        $quote->method('getPayment')->willReturn($payment);
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($quote);

        $manager = new AffirmCheckoutManager(
            $session,
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->createMock(ResourceInterface::class),
            $this->createMock(ObjectManagerInterface::class),
            $this->createMock(FinancingProgram::class),
            $affirmConfig,
            $this->createMock(Logger::class),
            $this->createMock(Region::class),
            $this->createMock(ImageHelper::class),
            $this->createMock(UrlInterface::class),
            $provider
        );

        $this->assertArrayNotHasKey('merchant_urls', json_decode($manager->initCheckout(false), true));
    }
}

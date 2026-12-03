<?php
namespace Astound\Affirm\Test\Unit\Model;

use Astound\Affirm\Gateway\Helper\Util;
use Astound\Affirm\Helper\FinancingProgram;
use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\AffirmCheckoutManager;
use Astound\Affirm\Model\Config;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\Region;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Math\Random;
use Magento\Framework\Module\ResourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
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
            $imageHelper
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
}

<?php
namespace Astound\Affirm\Test\Unit\Model\Express\PDP;

use Astound\Affirm\Model\Express\PDP\ProductSupport;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductSupportTest extends TestCase
{
    private function product(
        string $type = 'simple',
        bool $disabled = false,
        bool $visible = true,
        bool $salable = true,
        array $optionTypes = []
    ): Product {
        $options = array_map(function ($optionType) {
            $option = $this->createMock(Option::class);
            $option->method('getType')->willReturn($optionType);
            return $option;
        }, $optionTypes);
        $product = $this->createMock(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $product->method('isDisabled')->willReturn($disabled);
        $product->method('isVisibleInSiteVisibility')->willReturn($visible);
        $product->method('isSalable')->willReturn($salable);
        $product->method('getOptions')->willReturn($options);
        return $product;
    }

    #[DataProvider('supportedTypes')]
    public function testSimpleConfigurableAndBundleAreSupported(string $type): void
    {
        $this->assertTrue((new ProductSupport())->isSupported($this->product($type)));
    }

    public static function supportedTypes(): array
    {
        return ['simple' => ['simple'], 'configurable' => ['configurable'], 'bundle' => ['bundle']];
    }

    #[DataProvider('unsupportedTypes')]
    public function testOtherTypesAreNot(string $type): void
    {
        $this->assertFalse((new ProductSupport())->isSupported($this->product($type)));
    }

    public static function unsupportedTypes(): array
    {
        return [
            'grouped' => ['grouped'],
            'virtual' => ['virtual'],
            'downloadable' => ['downloadable'],
            'giftcard' => ['giftcard'],
        ];
    }

    public function testADisabledHiddenOrUnsalableProductIsNot(): void
    {
        $support = new ProductSupport();

        $this->assertFalse($support->isSupported($this->product('simple', true)));
        $this->assertFalse($support->isSupported($this->product('simple', false, false)));
        $this->assertFalse($support->isSupported($this->product('simple', false, true, false)));
    }

    #[DataProvider('unsupportedOptionTypes')]
    public function testAnOptionTheItemCannotCarryMakesItUnsupported(string $optionType): void
    {
        $support = new ProductSupport();

        $this->assertFalse($support->isSupported($this->product('simple', false, true, true, ['field', $optionType])));
    }

    public static function unsupportedOptionTypes(): array
    {
        return ['file' => ['file'], 'date' => ['date'], 'date_time' => ['date_time'], 'time' => ['time']];
    }

    public function testTextAndSelectOptionsAreSupported(): void
    {
        $types = ['field', 'area', 'drop_down', 'radio', 'checkbox', 'multiple'];

        $this->assertTrue((new ProductSupport())->isSupported($this->product('simple', false, true, true, $types)));
    }
}

<?php
namespace Astound\Affirm\Test\Unit\Model\Config\Backend;

use Astound\Affirm\Model\Config\Backend\CartLayout;
use Astound\Affirm\Model\Config\Backend\MinicartLayout;
use Astound\Affirm\Model\Config\Backend\PdpLayout;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AbstractLayoutTest extends TestCase
{
    private function layout(string $class, string $value)
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));

        $model = new $class(
            $context,
            $this->createMock(Registry::class),
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(TypeListInterface::class)
        );
        $model->setData('value', $value);
        return $model;
    }

    private function afterLoad($model): void
    {
        $method = new \ReflectionMethod($model, '_afterLoad');
        $method->setAccessible(true);
        $method->invoke($model);
    }

    public static function layouts(): array
    {
        return [
            'minicart' => [MinicartLayout::class],
            'cart' => [CartLayout::class],
            'pdp' => [PdpLayout::class],
        ];
    }

    #[DataProvider('layouts')]
    public function testDefaultLayoutIsReadFromItsFile(string $class): void
    {
        $default = $class::getDefaultLayout();

        $this->assertNotSame('', $default);
        $this->assertSame(rtrim($default), $default);
    }

    #[DataProvider('layouts')]
    public function testEmptyValueIsSavedEmpty(string $class): void
    {
        $model = $this->layout($class, "  \n ");
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    #[DataProvider('layouts')]
    public function testValueUnchangedFromDefaultIsSavedEmpty(string $class): void
    {
        $model = $this->layout($class, $class::getDefaultLayout());
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    #[DataProvider('layouts')]
    public function testDefaultPostedWithBrowserLineBreaksIsSavedEmpty(string $class): void
    {
        $posted = str_replace("\n", "\r\n", $class::getDefaultLayout()) . "\r\n";
        $model = $this->layout($class, $posted);
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    #[DataProvider('layouts')]
    public function testCustomizedLayoutIsKept(string $class): void
    {
        $custom = '<div class="my-affirm-button"></div>';
        $model = $this->layout($class, $custom);
        $model->beforeSave();

        $this->assertSame($custom, $model->getValue());
    }

    #[DataProvider('layouts')]
    public function testEmptyStoredValueShowsDefaultInAdmin(string $class): void
    {
        $model = $this->layout($class, '');
        $this->afterLoad($model);

        $this->assertSame($class::getDefaultLayout(), $model->getValue());
    }

    #[DataProvider('layouts')]
    public function testStoredCustomValueIsNotReplacedOnLoad(string $class): void
    {
        $custom = '<div class="my-affirm-button"></div>';
        $model = $this->layout($class, $custom);
        $this->afterLoad($model);

        $this->assertSame($custom, $model->getValue());
    }

    private function minicartLayoutWithStyle(string $style, string $value): MinicartLayout
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with(MinicartLayout::STYLE_PATH)->willReturn($style);

        $model = new MinicartLayout(
            $context,
            $this->createMock(Registry::class),
            $scopeConfig,
            $this->createMock(TypeListInterface::class)
        );
        $model->setData('value', $value);
        return $model;
    }

    public function testMinicartLayoutShowsTheDefaultOfTheStoredStyleWhenNothingIsSaved(): void
    {
        $model = $this->minicartLayoutWithStyle(MinicartLayout::STYLE_BUY_NOW, '');
        $this->afterLoad($model);

        $this->assertSame(MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_BUY_NOW), $model->getValue());
    }

    public function testMinicartLayoutUnchangedFromTheStoredStylesDefaultIsSavedEmpty(): void
    {
        $model = $this->minicartLayoutWithStyle(
            MinicartLayout::STYLE_AS_LOW_AS,
            MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_AS_LOW_AS)
        );
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    public function testMinicartLayoutOfAnotherStyleIsKeptAsCustomMarkup(): void
    {
        // The stored style is "as low as", but the posted markup is the buy now one: it is the merchant's own
        $posted = MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_BUY_NOW);
        $model = $this->minicartLayoutWithStyle(MinicartLayout::STYLE_AS_LOW_AS, $posted);
        $model->beforeSave();

        $this->assertSame($posted, $model->getValue());
    }

    public function testMinicartLayoutIsComparedWithTheStylePostedWithIt(): void
    {
        // Another style is selected and saved together with its default markup, which the admin filled in
        $model = $this->minicartLayoutWithStyle(
            MinicartLayout::STYLE_AS_LOW_AS,
            MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_BUY_NOW)
        );
        $model->setData('fieldset_data', ['minicart_style' => MinicartLayout::STYLE_BUY_NOW]);
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    public function testMinicartLayoutReadsTheStyleAtTheWebsiteBeingLoaded(): void
    {
        // The admin form sets the website but no scope when it loads a field
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn ($path, $scope = 'default', $scopeId = null) =>
                $path === MinicartLayout::STYLE_PATH && $scope === 'websites' && (string)$scopeId === '2'
                    ? MinicartLayout::STYLE_BUY_NOW
                    : MinicartLayout::STYLE_OR_CONTINUE_WITH
        );
        $model = new MinicartLayout(
            $context,
            $this->createMock(Registry::class),
            $scopeConfig,
            $this->createMock(TypeListInterface::class)
        );
        $model->setData('value', '');
        $model->setData('website', '2');
        $this->afterLoad($model);

        $this->assertSame(MinicartLayout::getDefaultLayout(MinicartLayout::STYLE_BUY_NOW), $model->getValue());
    }

    private function cartLayoutWithStyle(string $style, string $value): CartLayout
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with(CartLayout::STYLE_PATH)->willReturn($style);

        $model = new CartLayout(
            $context,
            $this->createMock(Registry::class),
            $scopeConfig,
            $this->createMock(TypeListInterface::class)
        );
        $model->setData('value', $value);
        return $model;
    }

    public function testCartLayoutShowsTheDefaultOfTheStoredStyleWhenNothingIsSaved(): void
    {
        $model = $this->cartLayoutWithStyle(CartLayout::STYLE_BUY_NOW, '');
        $this->afterLoad($model);

        $this->assertSame(CartLayout::getDefaultLayout(CartLayout::STYLE_BUY_NOW), $model->getValue());
    }

    public function testCartLayoutUnchangedFromTheStoredStylesDefaultIsSavedEmpty(): void
    {
        $model = $this->cartLayoutWithStyle(
            CartLayout::STYLE_AS_LOW_AS,
            CartLayout::getDefaultLayout(CartLayout::STYLE_AS_LOW_AS)
        );
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    public function testCartLayoutIsComparedWithTheStylePostedWithIt(): void
    {
        $model = $this->cartLayoutWithStyle(
            CartLayout::STYLE_AS_LOW_AS,
            CartLayout::getDefaultLayout(CartLayout::STYLE_BUY_NOW)
        );
        $model->setData('fieldset_data', ['cart_style' => CartLayout::STYLE_BUY_NOW]);
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    public function testCartLayoutReadsTheStyleAtTheWebsiteBeingLoaded(): void
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn ($path, $scope = 'default', $scopeId = null) =>
                $path === CartLayout::STYLE_PATH && $scope === 'websites' && (string)$scopeId === '2'
                    ? CartLayout::STYLE_BUY_NOW
                    : CartLayout::STYLE_CHECK_OUT_WITH
        );
        $model = new CartLayout(
            $context,
            $this->createMock(Registry::class),
            $scopeConfig,
            $this->createMock(TypeListInterface::class)
        );
        $model->setData('value', '');
        $model->setData('website', '2');
        $this->afterLoad($model);

        $this->assertSame(CartLayout::getDefaultLayout(CartLayout::STYLE_BUY_NOW), $model->getValue());
    }
}

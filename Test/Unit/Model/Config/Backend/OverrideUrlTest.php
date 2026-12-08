<?php
namespace Astound\Affirm\Test\Unit\Model\Config\Backend;

use Astound\Affirm\Model\Config\Backend\OverrideUrl;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OverrideUrlTest extends TestCase
{
    private function override(string $value): OverrideUrl
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));
        $model = new OverrideUrl(
            $context,
            $this->createMock(Registry::class),
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(TypeListInterface::class)
        );
        $model->setData('value', $value);
        return $model;
    }

    public function testEmptyValueIsAllowedAndStaysEmpty(): void
    {
        $model = $this->override('   ');
        $model->beforeSave();

        $this->assertSame('', $model->getValue());
    }

    public function testHttpsUrlIsAcceptedAndTrimmed(): void
    {
        $model = $this->override('  https://api.thor.example.com  ');
        $model->beforeSave();

        $this->assertSame('https://api.thor.example.com', $model->getValue());
    }

    public static function invalidUrls(): array
    {
        return [
            'http' => ['http://api.thor.example.com'],
            'no scheme' => ['api.thor.example.com'],
            'single label host' => ['https://thor'],
            'junk' => ['not a url'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function testAnythingElseIsRejected(string $value): void
    {
        $this->expectException(LocalizedException::class);

        $this->override($value)->beforeSave();
    }
}

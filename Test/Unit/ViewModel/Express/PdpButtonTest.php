<?php
namespace Astound\Affirm\Test\Unit\ViewModel\Express;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\Model\Express\ProductSupport;
use Astound\Affirm\ViewModel\Express\PdpButton;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\TestCase;

class PdpButtonTest extends TestCase
{
    private function product(): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn('12');
        $product->method('getFinalPrice')->willReturn(19.99);
        return $product;
    }

    private function viewModel(
        array $config,
        bool $supported = true,
        ?\Throwable $failure = null,
        ?Logger $logger = null,
        ?ProductSupport $support = null
    ): PdpButton {
        $buttonConfig = $this->createMock(ButtonConfig::class);
        if ($failure) {
            $buttonConfig->method('getPdpConfig')->willThrowException($failure);
        } else {
            $buttonConfig->method('getPdpConfig')->willReturn($config);
        }
        if (!$support) {
            $support = $this->createMock(ProductSupport::class);
            $support->method('isSupported')->willReturn($supported);
        }

        return new PdpButton($buttonConfig, $support, $logger ?: $this->createMock(Logger::class));
    }

    public function testTheComponentGetsTheConfigTheProductAndItsAmount(): void
    {
        $init = json_decode(
            $this->viewModel(['pdpActive' => true, 'pdpLayout' => '<div>x</div>'])->getInitJson($this->product()),
            true
        );
        $component = $init['#affirm-express-pdp']['Magento_Ui/js/core/app']['components']['affirm-express-pdp'];

        $this->assertSame('Astound_Affirm/js/view/express-button', $component['component']);
        $this->assertSame('pdp', $component['location']);
        $this->assertSame(
            ['pdpActive' => true, 'pdpLayout' => '<div>x</div>', 'productId' => 12, 'amount' => 1999],
            $component['expressConfig']
        );
    }

    public function testMarkupInTheConfigCannotCloseTheScriptTag(): void
    {
        $json = $this->viewModel(['pdpLayout' => '</script><script>alert(1)</script>'])->getInitJson($this->product());

        $this->assertStringNotContainsString('<', $json);
    }

    public function testNothingIsRenderedWhenTheButtonIsOff(): void
    {
        $this->assertSame('', $this->viewModel([])->getInitJson($this->product()));
    }

    public function testNothingIsRenderedForAProductTheButtonCannotBuy(): void
    {
        $this->assertSame('', $this->viewModel(['pdpActive' => true], false)->getInitJson($this->product()));
    }

    public function testTheProductIsNotCheckedWhenTheButtonIsOff(): void
    {
        $support = $this->createMock(ProductSupport::class);
        $support->expects($this->never())->method('isSupported');

        $this->assertSame('', $this->viewModel([], true, null, null, $support)->getInitJson($this->product()));
    }

    public function testNothingIsRenderedAndTheErrorIsLoggedWhenTheConfigCannotBeBuilt(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('error')->with(
            $this->stringContains('product page config could not be built'),
            ['exception' => 'Affirm is unavailable']
        );
        $viewModel = $this->viewModel([], true, new \RuntimeException('Affirm is unavailable'), $logger);

        $this->assertSame('', $viewModel->getInitJson($this->product()));
    }
}

<?php
namespace Astound\Affirm\Test\Unit\ViewModel\Express;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\ViewModel\Express\CartButton;
use PHPUnit\Framework\TestCase;

class CartButtonTest extends TestCase
{
    private function viewModel(array $cartConfig, ?\Throwable $failure = null, ?Logger $logger = null): CartButton
    {
        $buttonConfig = $this->createMock(ButtonConfig::class);
        if ($failure) {
            $buttonConfig->method('getCartConfig')->willThrowException($failure);
        } else {
            $buttonConfig->method('getCartConfig')->willReturn($cartConfig);
        }

        return new CartButton($buttonConfig, $logger ?: $this->createMock(Logger::class));
    }

    public function testTheComponentGetsTheCartConfigFromThePageItself()
    {
        $init = json_decode($this->viewModel(['cartActive' => true, 'cartLayout' => '<div>x</div>'])->getInitJson(), true);
        $component = $init['#affirm-express-cart']['Magento_Ui/js/core/app']['components']['affirm-express-cart'];

        $this->assertSame('Astound_Affirm/js/view/express-button', $component['component']);
        $this->assertSame('cart', $component['location']);
        $this->assertSame(['cartActive' => true, 'cartLayout' => '<div>x</div>'], $component['expressConfig']);
    }

    public function testMarkupInTheConfigCannotCloseTheScriptTag()
    {
        $json = $this->viewModel(['cartLayout' => '</script><script>alert(1)</script>'])->getInitJson();

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringNotContainsString('<', $json);
    }

    public function testNothingIsRenderedWhenTheButtonIsOff()
    {
        $this->assertSame('', $this->viewModel([])->getInitJson());
    }

    public function testNothingIsRenderedAndTheErrorIsLoggedWhenTheConfigCannotBeBuilt()
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('error')->with(
            $this->stringContains('cart config could not be built'),
            ['exception' => 'Affirm is unavailable']
        );
        $viewModel = $this->viewModel([], new \RuntimeException('Affirm is unavailable'), $logger);

        $this->assertSame('', $viewModel->getInitJson());
    }
}

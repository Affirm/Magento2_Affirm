<?php
namespace Astound\Affirm\Test\Unit\Controller\Payment;

use Astound\Affirm\Controller\Payment\Confirm;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Helper\SentryReporter;
use Astound\Affirm\Model\Checkout;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Quote\Api\GuestCartRepositoryInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

/**
 * The confirmation of a product page Express purchase names its quote in the URL; a URL that names one that cannot
 * be used must not place an order from the shopper's cart instead.
 */
class ConfirmProductQuoteTest extends TestCase
{
    /** @var Checkout|\PHPUnit\Framework\MockObject\MockObject */
    private $checkout;

    /** @var MessageManagerInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $messageManager;

    /** @var Redirect|\PHPUnit\Framework\MockObject\MockObject */
    private $redirect;

    /**
     * A quote that keeps its real getData()/setData(), so magic accessors like getCustomerId() work
     */
    private function quote(): Quote
    {
        return $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getItemsCount'])
            ->getMock();
    }

    private function confirm(array $params, ?Quote $productQuote, bool $quoteExists = true): Confirm
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn('checkout-token');
        $request->method('getParam')->willReturnCallback(fn($name) => $params[$name] ?? null);

        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($this->quote());

        $cartRepository = $this->createMock(GuestCartRepositoryInterface::class);
        if ($quoteExists) {
            $cartRepository->method('get')->willReturn($productQuote);
        } else {
            $cartRepository->method('get')->willThrowException(new NoSuchEntityException());
        }

        $this->redirect = $this->createMock(Redirect::class);
        $resultFactory = $this->createMock(ResultFactory::class);
        $resultFactory->method('create')->willReturn($this->redirect);
        $this->checkout = $this->createMock(Checkout::class);
        $this->messageManager = $this->createMock(MessageManagerInterface::class);

        return new Confirm(
            $this->checkout,
            $session,
            $resultFactory,
            $this->messageManager,
            $this->createMock(EventManagerInterface::class),
            $request,
            $cartRepository,
            $this->createMock(\Astound\Affirm\Model\Payment\ConfirmUrlSignature::class),
            $this->createMock(\Magento\Quote\Api\CartRepositoryInterface::class),
            $this->createMock(\Astound\Affirm\Model\Config::class),
            $this->createMock(AffirmLoggerInterface::class),
            $this->createMock(SentryReporter::class)
        );
    }

    private function assertRejected(Confirm $confirm): void
    {
        $this->checkout->expects($this->never())->method('place');
        $this->checkout->expects($this->never())->method('useExpressProductQuote');
        $this->messageManager->expects($this->once())->method('addExceptionMessage')
            ->with($this->isInstanceOf(LocalizedException::class));
        $this->redirect->expects($this->once())->method('setPath')->with('checkout/cart')->willReturnSelf();

        $confirm->execute();
    }

    public function testAnUnknownCartIdIsRejectedWithoutPlacingAnOrder(): void
    {
        $this->assertRejected($this->confirm(['express_cart_id' => 'nope'], null, false));
    }

    public function testAQuoteThatIsNoLongerActiveIsRejected(): void
    {
        $quote = $this->quote();
        $quote->setData('is_active', 0);

        $this->assertRejected($this->confirm(['express_cart_id' => str_repeat('a', 32)], $quote));
    }

    public function testAQuoteOfACustomerIsRejected(): void
    {
        $quote = $this->quote();
        $quote->setData('is_active', 1);
        $quote->setData('customer_id', 9);

        $this->assertRejected($this->confirm(['express_cart_id' => str_repeat('a', 32)], $quote));
    }
}

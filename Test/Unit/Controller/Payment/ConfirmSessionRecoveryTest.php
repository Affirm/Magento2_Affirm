<?php
namespace Astound\Affirm\Test\Unit\Controller\Payment;

use Astound\Affirm\Controller\Payment\Confirm;
use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Model\Checkout;
use Astound\Affirm\Model\CheckoutFlowType;
use Astound\Affirm\Model\Config;
use Astound\Affirm\Model\Payment\ConfirmUrlSignature;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\GuestCartRepositoryInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

/**
 * Affirm's confirmation POST is cross-site, so the browser may not send the session cookie back. The confirm URL
 * then names the quote and signs it, and the quote is taken from there, but only when the session has none.
 */
class ConfirmSessionRecoveryTest extends TestCase
{
    /** @var Checkout|\PHPUnit\Framework\MockObject\MockObject */
    private $checkout;

    /** @var Session|\PHPUnit\Framework\MockObject\MockObject */
    private $session;

    /** @var CartRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $cartRepository;

    /** @var AffirmLoggerInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $logger;

    /**
     * A quote that keeps its real getData()/setData(), so magic accessors like getGrandTotal() work
     */
    private function quote(?int $id, float $grandTotal = 0.0, ?int $customerId = null): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getItemsCount'])
            ->getMock();
        $quote->method('getId')->willReturn($id);
        $quote->setData('grand_total', $grandTotal);
        $quote->setData('customer_id', $customerId);
        return $quote;
    }

    /**
     * The real signature class, so the tests fail if the parameters are read in the wrong order
     */
    private function signature(): ConfirmUrlSignature
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->with('crypt/key')->willReturn('test-crypt-key');
        return new ConfirmUrlSignature($deploymentConfig);
    }

    /**
     * The query parameters a confirm URL for a quote carries
     */
    private function signed(int $quoteId, ?int $now = null): array
    {
        return $this->signature()->getParams($quoteId, $now);
    }

    private function confirm(
        array $params,
        Quote $sessionQuote,
        string $flowType = CheckoutFlowType::CHECKOUT_FLOW_REDIRECT
    ): Confirm
    {
        $request = $this->createMock(Http::class);
        $request->method('getPostValue')->willReturn('checkout-token');
        $request->method('getParam')->willReturnCallback(fn($name) => $params[$name] ?? null);

        $this->session = $this->createMock(Session::class);
        $this->session->method('getQuote')->willReturn($sessionQuote);

        $signature = $this->signature();

        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);

        $guestCartRepository = $this->createMock(GuestCartRepositoryInterface::class);
        $guestCartRepository->method('get')->willThrowException(new NoSuchEntityException());

        $redirect = $this->createMock(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $resultFactory = $this->createMock(ResultFactory::class);
        $resultFactory->method('create')->willReturn($redirect);

        $this->checkout = $this->createMock(Checkout::class);
        // The order is not placed here: the test is about which quote it would be placed from
        $this->checkout->method('place')->willThrowException(new LocalizedException(__('stop')));

        $this->logger = $this->createMock(AffirmLoggerInterface::class);
        $affirmConfig = $this->createMock(Config::class);
        $affirmConfig->method('getCheckoutFlowType')->willReturn($flowType);

        return new Confirm(
            $this->checkout,
            $this->session,
            $resultFactory,
            $this->createMock(MessageManagerInterface::class),
            $this->createMock(EventManagerInterface::class),
            $request,
            $guestCartRepository,
            $signature,
            $this->cartRepository,
            $affirmConfig,
            $this->logger,
            $this->createMock(\Astound\Affirm\Helper\SentryReporter::class)
        );
    }

    public function testAnEmptySessionGetsTheQuoteOfTheSignedUrl(): void
    {
        $guestQuote = $this->quote(42, 100.0);
        $confirm = $this->confirm($this->signed(42), $this->quote(null));
        $this->cartRepository->expects($this->once())->method('getActive')->with(42)->willReturn($guestQuote);

        $this->session->expects($this->once())->method('replaceQuote')->with($guestQuote);
        $this->logger->expects($this->once())->method('info')
            ->with($this->stringContains('recovered it from the signed URL'), ['quote_id' => '42']);
        $confirm->execute();

        $this->assertSame($guestQuote, $this->checkout->quote);
    }

    public function testASessionQuoteThatTheUrlNamesIsLeftAlone(): void
    {
        $confirm = $this->confirm($this->signed(7), $this->quote(7, 55.0));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $confirm->execute();
    }

    public function testASessionQuoteIsLeftAloneWhenTheUrlHasNoQuote(): void
    {
        $confirm = $this->confirm([], $this->quote(7, 55.0));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $confirm->execute();
    }

    public function testASessionQuoteIsNotReplacedByADifferentQuoteOfTheUrl(): void
    {
        $confirm = $this->confirm($this->signed(42), $this->quote(50, 55.0));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $confirm->execute();
    }

    public function testAWrongSignatureIsNotTrusted(): void
    {
        $confirm = $this->confirm(['quote_id' => '42', 'quote_sig' => 'forged'], $this->quote(null));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        // The log names the quote the URL claims, never the signature that was sent
        $this->logger->expects($this->once())->method('warning')
            ->with($this->stringContains('invalid or expired'), ['quote_id' => '42']);
        $confirm->execute();
    }

    public function testAnExpiredUrlIsNotTrusted(): void
    {
        $confirm = $this->confirm($this->signed(42, 1), $this->quote(null));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $confirm->execute();
    }

    public function testAnUrlWithoutQuoteParamsChangesNothing(): void
    {
        $confirm = $this->confirm([], $this->quote(null));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $confirm->execute();
    }

    public function testAQuoteThatNoLongerExistsOrIsNotActiveChangesNothing(): void
    {
        $confirm = $this->confirm($this->signed(42), $this->quote(null));
        $this->cartRepository->method('getActive')->willThrowException(new NoSuchEntityException());

        $this->session->expects($this->never())->method('replaceQuote');
        $this->logger->expects($this->once())->method('warning')
            ->with($this->stringContains('not found or no longer active'), ['quote_id' => '42']);
        $confirm->execute();
    }

    public function testTheQuoteOfACustomerNeedsTheirOwnSession(): void
    {
        $confirm = $this->confirm($this->signed(42), $this->quote(null));
        $this->cartRepository->method('getActive')->willReturn($this->quote(42, 100.0, 9));

        $this->session->expects($this->never())->method('replaceQuote');
        $this->logger->expects($this->once())->method('warning')
            ->with($this->stringContains('belongs to a customer'), ['quote_id' => '42']);
        $confirm->execute();
    }

    public function testAProductPagePurchaseDoesNotUseTheSignedUrl(): void
    {
        $confirm = $this->confirm(
            ['express_cart_id' => str_repeat('a', 32)] + $this->signed(42),
            $this->quote(null)
        );
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        // Not a recovery attempt at all, so nothing to log
        $this->logger->expects($this->never())->method($this->anything());
        $confirm->execute();
    }

    public function testTheModalDoesNotRecoverTheQuoteFromTheUrl(): void
    {
        $confirm = $this->confirm($this->signed(42), $this->quote(null), CheckoutFlowType::CHECKOUT_FLOW_MODAL);
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $this->logger->expects($this->never())->method($this->anything());
        $confirm->execute();
    }

    public function testAnArrayQuoteIdIsIgnoredNotAnError(): void
    {
        $confirm = $this->confirm(['quote_id' => ['1']], $this->quote(null));
        $this->cartRepository->expects($this->never())->method('getActive');

        $this->session->expects($this->never())->method('replaceQuote');
        $this->logger->expects($this->once())->method('warning')
            ->with($this->stringContains('not a scalar'));
        $confirm->execute();
    }
}

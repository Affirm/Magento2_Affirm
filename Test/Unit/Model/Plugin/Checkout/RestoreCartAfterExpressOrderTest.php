<?php
namespace Astound\Affirm\Test\Unit\Model\Plugin\Checkout;

use Astound\Affirm\Model\Plugin\Checkout\RestoreCartAfterExpressOrder;
use Magento\Checkout\Model\Session;
use PHPUnit\Framework\TestCase;

class RestoreCartAfterExpressOrderTest extends TestCase
{
    private function session(): Session
    {
        return $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setQuoteId'])
            ->addMethods(['getAffirmExpressRestoreQuoteId', 'unsAffirmExpressRestoreQuoteId'])
            ->getMock();
    }

    public function testPutsTheCartBackAfterTheQuoteIsCleared(): void
    {
        $session = $this->session();
        $session->method('getAffirmExpressRestoreQuoteId')->willReturn(55);
        $session->expects($this->once())->method('unsAffirmExpressRestoreQuoteId');
        $session->expects($this->once())->method('setQuoteId')->with(55);

        $this->assertSame($session, (new RestoreCartAfterExpressOrder())->afterClearQuote($session, $session));
    }

    public function testDoesNothingWhenNoCartWasNoted(): void
    {
        $session = $this->session();
        $session->method('getAffirmExpressRestoreQuoteId')->willReturn(null);
        $session->expects($this->never())->method('unsAffirmExpressRestoreQuoteId');
        $session->expects($this->never())->method('setQuoteId');

        (new RestoreCartAfterExpressOrder())->afterClearQuote($session, $session);
    }
}

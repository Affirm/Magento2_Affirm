<?php
namespace Astound\Affirm\Test\Unit\Model\Plugin\Checkout;

use Astound\Affirm\Model\Plugin\Checkout\RestoreCartAfterExpressOrder;
use Magento\Checkout\Model\Session;
use Magento\Framework\Session\SessionManager;
use Magento\Framework\Session\Storage;
use PHPUnit\Framework\TestCase;

class RestoreCartAfterExpressOrderTest extends TestCase
{
    private const KEY = 'affirm_express_restore_quote_id';

    /**
     * A session whose get/set/uns calls are the real ones over a real storage, so the magic accessors the plugin
     * uses work; only setQuoteId (which needs the store manager) is replaced.
     */
    private function session(Storage $storage): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setQuoteId'])
            ->getMock();
        $property = new \ReflectionProperty(SessionManager::class, 'storage');
        $property->setValue($session, $storage);
        return $session;
    }

    public function testPutsTheCartBackAfterTheQuoteIsCleared(): void
    {
        $storage = new Storage('default', [self::KEY => 55]);
        $session = $this->session($storage);
        $session->expects($this->once())->method('setQuoteId')->with(55);

        $this->assertSame($session, (new RestoreCartAfterExpressOrder())->afterClearQuote($session, $session));
        $this->assertNull($storage->getData(self::KEY));
    }

    public function testDoesNothingWhenNoCartWasNoted(): void
    {
        $session = $this->session(new Storage());
        $session->expects($this->never())->method('setQuoteId');

        (new RestoreCartAfterExpressOrder())->afterClearQuote($session, $session);
    }
}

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

    private const ORDER_KEY = 'affirm_express_order_quote_id';

    private function clear(Session $session): Session
    {
        return (new RestoreCartAfterExpressOrder())->aroundClearQuote($session, function () use ($session) {
            return $session;
        });
    }

    public function testPutsTheCartBackAfterTheSuccessPageOfTheExpressOrder(): void
    {
        $storage = new Storage('default', [self::KEY => 55, self::ORDER_KEY => 90, 'last_success_quote_id' => 90]);
        $session = $this->session($storage);
        $session->expects($this->once())->method('setQuoteId')->with(55);

        $this->assertSame($session, $this->clear($session));
        $this->assertNull($storage->getData(self::KEY));
        $this->assertNull($storage->getData(self::ORDER_KEY));
    }

    public function testDoesNotRestoreAfterTheSuccessPageOfAnotherOrder(): void
    {
        // The shopper left before the express success page, then bought something else
        $storage = new Storage('default', [self::KEY => 55, self::ORDER_KEY => 90, 'last_success_quote_id' => 123]);
        $session = $this->session($storage);
        $session->expects($this->never())->method('setQuoteId');

        $this->clear($session);
        $this->assertNull($storage->getData(self::KEY));
        $this->assertNull($storage->getData(self::ORDER_KEY));
    }

    public function testDoesNothingWhenNoCartWasNoted(): void
    {
        $session = $this->session(new Storage('default', ['last_success_quote_id' => 90]));
        $session->expects($this->never())->method('setQuoteId');

        $this->clear($session);
    }
}

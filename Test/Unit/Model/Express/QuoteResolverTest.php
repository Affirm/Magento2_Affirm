<?php
namespace Astound\Affirm\Test\Unit\Model\Express;

use Astound\Affirm\Model\Express\Errors;
use Astound\Affirm\Model\Express\QuoteResolver;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\DataObject;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartSearchResultsInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class QuoteResolverTest extends TestCase
{
    /** @var array filters the resolver put on the search criteria, as [field => value] */
    private $filters = [];

    private function quote(int $storeId = 1, string $currency = 'USD'): DataObject
    {
        return new DataObject(['store_id' => $storeId, 'quote_currency_code' => $currency]);
    }

    /**
     * @param DataObject[] $items Quotes the repository returns, keyed by quote id like the real one
     * @param int $storeId Store the callback URL was served from
     */
    private function resolver(array $items, int $storeId = 1): QuoteResolver
    {
        $this->filters = [];

        $builder = $this->createMock(SearchCriteriaBuilder::class);
        $builder->method('addFilter')->willReturnCallback(function ($field, $value) use ($builder) {
            $this->filters[$field] = $value;
            return $builder;
        });
        $builder->method('setPageSize')->willReturnSelf();
        $builder->method('create')->willReturn($this->createMock(SearchCriteria::class));

        $results = $this->createMock(CartSearchResultsInterface::class);
        $results->method('getItems')->willReturn($items);
        $cartRepository = $this->createMock(CartRepositoryInterface::class);
        $cartRepository->expects($this->once())->method('getList')->willReturn($results);

        $store = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $store->method('getId')->willReturn($storeId);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new QuoteResolver($cartRepository, $builder, $storeManager);
    }

    private function assertRejected(
        QuoteResolver $resolver,
        string $currency,
        string $code,
        string $message,
        array $fields = []
    ): void {
        $resolution = $resolver->resolve('000000017', $currency);

        $this->assertFalse($resolution->isResolved());
        $this->assertNull($resolution->getQuote());
        $expected = ['error_code' => $code, 'message' => $message];
        if ($fields) {
            $expected['fields'] = $fields;
        }
        $this->assertSame($expected, $resolution->getError());
    }

    public function testResolvesTheActiveQuoteOfTheStoreByReservedOrderId()
    {
        $quote = $this->quote();
        $resolution = $this->resolver([42 => $quote])->resolve('000000017', 'USD');

        $this->assertTrue($resolution->isResolved());
        $this->assertNull($resolution->getError());
        $this->assertSame($quote, $resolution->getQuote());
        $this->assertSame(['reserved_order_id' => '000000017', 'is_active' => 1, 'store_id' => 1], $this->filters);
    }

    public function testOnlyTheStoreTheCallbackWasServedFromIsSearched()
    {
        // Reserved order ids repeat across stores, so the store has to be in the query itself: with a page size of 1
        // another store's quote could otherwise come back first and hide this store's quote.
        $this->resolver([42 => $this->quote(3)], 3)->resolve('000000017', 'USD');

        $this->assertSame(3, $this->filters['store_id']);
    }

    public function testCurrencyIsMatchedCaseInsensitively()
    {
        $quote = $this->quote(1, 'USD');

        $resolution = $this->resolver([42 => $quote])->resolve('000000017', 'usd');

        $this->assertTrue($resolution->isResolved());
        $this->assertSame($quote, $resolution->getQuote());
    }

    public function testUnknownOrderIsOrderNotFound()
    {
        $this->assertRejected(
            $this->resolver([]),
            'USD',
            Errors::ORDER_NOT_FOUND,
            'No active order found for order_id'
        );
    }

    public function testCurrencyDifferentFromTheQuotesIsCurrencyMismatch()
    {
        $this->assertRejected(
            $this->resolver([42 => $this->quote(1, 'USD')]),
            'CAD',
            Errors::CURRENCY_MISMATCH,
            'Currency does not match the order',
            ['currency']
        );
    }

    public function testMissingCurrencyIsCurrencyMismatchNotATypeError()
    {
        $resolution = $this->resolver([42 => $this->quote(1, 'USD')])->resolve('000000017', null);

        $this->assertFalse($resolution->isResolved());
        $this->assertSame(Errors::CURRENCY_MISMATCH, $resolution->getError()['error_code']);
    }

    public function testOrderNotFoundIsReportedBeforeAQuoteCurrencyMismatch()
    {
        $this->assertRejected(
            $this->resolver([]),
            'CAD',
            Errors::ORDER_NOT_FOUND,
            'No active order found for order_id'
        );
    }
}

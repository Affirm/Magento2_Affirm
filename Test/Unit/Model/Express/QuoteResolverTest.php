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
use Magento\Store\Model\Website;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class QuoteResolverTest extends TestCase
{
    /** @var array filters the resolver put on the search criteria, as [field => value] */
    private $filters = [];

    /** @var array condition types of those filters, as [field => type] */
    private $conditions = [];

    /** @var int[] page size the resolver asked for */
    private $pageSizes = [];

    private function quote(int $storeId = 1, string $currency = 'USD'): DataObject
    {
        return new DataObject(['store_id' => $storeId, 'quote_currency_code' => $currency]);
    }

    /**
     * @param DataObject[] $items Quotes the repository returns, keyed by quote id like the real one
     * @param int[] $websiteStoreIds Store views of the website the callback URL was served from
     */
    private function resolver(array $items, array $websiteStoreIds = [1]): QuoteResolver
    {
        $this->filters = [];
        $this->conditions = [];
        $this->pageSizes = [];

        $builder = $this->createMock(SearchCriteriaBuilder::class);
        $builder->method('addFilter')->willReturnCallback(
            function ($field, $value, $type = null) use ($builder) {
                $this->filters[$field] = $value;
                $this->conditions[$field] = $type;
                return $builder;
            }
        );
        $builder->method('setPageSize')->willReturnCallback(function ($size) use ($builder) {
            $this->pageSizes[] = $size;
            return $builder;
        });
        $builder->method('create')->willReturn($this->createMock(SearchCriteria::class));

        $results = $this->createMock(CartSearchResultsInterface::class);
        $results->method('getItems')->willReturn($items);
        $cartRepository = $this->createMock(CartRepositoryInterface::class);
        $cartRepository->expects($this->once())->method('getList')->willReturn($results);

        // Website::getStoreIds() is keyed by store id
        $website = $this->getMockBuilder(Website::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStoreIds'])
            ->getMock();
        $website->method('getStoreIds')->willReturn(array_combine($websiteStoreIds, $websiteStoreIds));
        $store = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getWebsite'])
            ->getMock();
        $store->method('getWebsite')->willReturn($website);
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

        $this->assertTrue($resolution->hasErrors());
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

        $this->assertFalse($resolution->hasErrors());
        $this->assertNull($resolution->getError());
        $this->assertSame($quote, $resolution->getQuote());
        $this->assertSame(['reserved_order_id' => '000000017', 'is_active' => 1, 'store_id' => [1]], $this->filters);
    }

    public function testEveryStoreViewOfTheWebsiteIsSearched()
    {
        // The callback resolves to the website's default view, but the cart was started on another view
        $quote = $this->quote(2);

        $resolution = $this->resolver([42 => $quote], [1, 2, 3])->resolve('000000017', 'USD');

        $this->assertSame([1, 2, 3], $this->filters['store_id']);
        $this->assertSame('in', $this->conditions['store_id']);
        $this->assertSame($quote, $resolution->getQuote());
    }

    public function testAsksForTwoRowsToDetectAnOrderIdThatIsNotUnique()
    {
        $this->resolver([42 => $this->quote()])->resolve('000000017', 'USD');

        $this->assertSame([2], $this->pageSizes);
    }

    public function testOrderIdMatchingTwoActiveQuotesIsRejectedInsteadOfGuessing()
    {
        $this->assertRejected(
            $this->resolver([42 => $this->quote(1), 43 => $this->quote(2)], [1, 2]),
            'USD',
            Errors::ORDER_NOT_FOUND,
            'order_id matches more than one active order'
        );
    }

    public function testCurrencyIsMatchedCaseInsensitively()
    {
        $quote = $this->quote(1, 'USD');

        $resolution = $this->resolver([42 => $quote])->resolve('000000017', 'usd');

        $this->assertFalse($resolution->hasErrors());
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

        $this->assertTrue($resolution->hasErrors());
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

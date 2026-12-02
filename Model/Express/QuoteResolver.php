<?php
namespace Astound\Affirm\Model\Express;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Resolves the active quote from Affirm's order_id (the quote's reserved order id, sent as
 * order_increment_id when the checkout object was built, see AffirmCheckoutManager::initCheckout).
 */
class QuoteResolver
{
    /** @var CartRepositoryInterface */
    private $cartRepository;

    /** @var SearchCriteriaBuilder */
    private $searchCriteriaBuilder;

    /** @var StoreManagerInterface */
    private $storeManager;

    public function __construct(
        CartRepositoryInterface $cartRepository,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        StoreManagerInterface $storeManager
    ) {
        $this->cartRepository = $cartRepository;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->storeManager = $storeManager;
    }

    /**
     * @param string $orderId
     * @param string $currency ISO 4217
     * @return QuoteResolution The quote, or ORDER_NOT_FOUND / CURRENCY_MISMATCH as an error
     */
    public function resolve($orderId, $currency)
    {
        // Reserved order ids come from per-store sequences, so two stores can have an active quote with the same id.
        // The quote must belong to the store the callback URL was served from, and that has to be part of the query:
        // with a page size of 1, another store's quote could be returned first and hide this store's quote.
        $criteria = $this->searchCriteriaBuilder
            ->addFilter('reserved_order_id', $orderId)
            ->addFilter('is_active', 1)
            ->addFilter('store_id', (int)$this->storeManager->getStore()->getId())
            ->setPageSize(1)
            ->create();
        $quotes = $this->cartRepository->getList($criteria)->getItems();
        // getItems() is keyed by quote id, not 0-indexed, so take the first (only, page size is 1) item with reset().
        // An empty result becomes null (reset([]) would give false) and is rejected as ORDER_NOT_FOUND below.
        $quote = $quotes ? reset($quotes) : null;

        if (!$quote) {
            return QuoteResolution::failed(Errors::ORDER_NOT_FOUND, 'No active order found for order_id');
        }

        // The currency must also be the one the order was created in (store-level support is StoreCurrencyValidator)
        if (strtoupper((string)$currency) !== strtoupper((string)$quote->getQuoteCurrencyCode())) {
            return QuoteResolution::failed(
                Errors::CURRENCY_MISMATCH,
                'Currency does not match the order',
                ['currency']
            );
        }
        return QuoteResolution::found($quote);
    }
}

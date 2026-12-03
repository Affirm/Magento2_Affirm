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
        // The callback URL is website-scoped, so the request resolves to the website's default store view, while the
        // quote carries the view the shopper was on. Match any view of the website, as Magento does when it loads
        // a quote (Quote::getSharedStoreIds()).
        // Reserved order ids come from per-store sequences and do not repeat by default, but custom prefixes can make
        // them repeat. Fetch two rows so that an id that is not unique is rejected instead of guessing a quote.
        $criteria = $this->searchCriteriaBuilder
            ->addFilter('reserved_order_id', $orderId)
            ->addFilter('is_active', 1)
            ->addFilter('store_id', $this->getWebsiteStoreIds(), 'in')
            ->setPageSize(2)
            ->create();
        $quotes = $this->cartRepository->getList($criteria)->getItems();
        if (count($quotes) > 1) {
            return QuoteResolution::failed(Errors::ORDER_NOT_FOUND, 'order_id matches more than one active order');
        }
        // getItems() is keyed by quote id, not 0-indexed, so take the first (only) item with reset().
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

    /**
     * @return int[] Ids of the store views of the current website
     */
    private function getWebsiteStoreIds()
    {
        return array_map('intval', array_values($this->storeManager->getStore()->getWebsite()->getStoreIds()));
    }
}

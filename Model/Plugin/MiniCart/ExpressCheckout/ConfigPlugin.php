<?php

namespace Astound\Affirm\Model\Plugin\MiniCart\ExpressCheckout;

use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Model\Express\ButtonConfig;

/**
 * Exposes what the minicart Express Checkout button needs as window.checkout.affirmExpress.
 * The minicart is rendered outside the checkout page, so window.checkoutConfig is not available there.
 * Nothing is added unless the minicart button is active, so the standard minicart config is unchanged.
 * The cart page button has its own config (see ViewModel\Express\CartButton).
 */
class ConfigPlugin
{
    /** @var ButtonConfig */
    private $buttonConfig;

    /** @var AffirmLoggerInterface */
    private $logger;

    /**
     * @param ButtonConfig $buttonConfig
     * @param AffirmLoggerInterface $logger
     */
    public function __construct(ButtonConfig $buttonConfig, AffirmLoggerInterface $logger)
    {
        $this->buttonConfig = $buttonConfig;
        $this->logger = $logger;
    }

    /**
     * @param \Magento\Checkout\Block\Cart\Sidebar $subject
     * @param array $result
     * @return array
     */
    public function afterGetConfig(\Magento\Checkout\Block\Cart\Sidebar $subject, array $result)
    {
        // This runs on every storefront page. If the Express config cannot be built, the minicart must still
        // render, so skip the button instead of failing the page.
        try {
            $config = $this->buttonConfig->getMinicartConfig();
            if ($config) {
                $result['affirmExpress'] = $config;
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                'Affirm express minicart config could not be built',
                ['exception' => $e->getMessage()]
            );
        }
        return $result;
    }
}

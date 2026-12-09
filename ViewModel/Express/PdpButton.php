<?php

namespace Astound\Affirm\ViewModel\Express;

use Astound\Affirm\Logger\Logger;
use Astound\Affirm\Model\Express\ButtonConfig;
use Astound\Affirm\Model\Express\ProductSupport;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Config of the Express Checkout button on the product page, given to the button component by the page itself,
 * like the cart page button.
 */
class PdpButton implements ArgumentInterface
{
    /** @var ButtonConfig */
    private $buttonConfig;

    /** @var ProductSupport */
    private $productSupport;

    /** @var Logger */
    private $logger;

    /**
     * @param ButtonConfig $buttonConfig
     * @param ProductSupport $productSupport
     * @param Logger $logger
     */
    public function __construct(ButtonConfig $buttonConfig, ProductSupport $productSupport, Logger $logger)
    {
        $this->buttonConfig = $buttonConfig;
        $this->productSupport = $productSupport;
        $this->logger = $logger;
    }

    /**
     * The page's x-magento-init settings for the button, or an empty string when there is no button to show:
     * the button is off, the product cannot be bought with it, or its config cannot be built.
     *
     * @param \Magento\Catalog\Model\Product $product The product being viewed
     * @return string
     */
    public function getInitJson($product)
    {
        try {
            // The setting first: most pages have the button off, and the product check loads its options
            $config = $this->buttonConfig->getPdpConfig();
            if (!$config || !$this->productSupport->isSupported($product)) {
                return '';
            }
        } catch (\Throwable $e) {
            $this->logger->error('Affirm express product page config could not be built', [
                'exception' => $e->getMessage()
            ]);
            return '';
        }

        return json_encode(
            [
                '#affirm-express-pdp' => [
                    'Magento_Ui/js/core/app' => [
                        'components' => [
                            'affirm-express-pdp' => [
                                'component' => 'Astound_Affirm/js/view/express-button',
                                'location' => 'pdp',
                                'expressConfig' => $config + [
                                    'productId' => (int)$product->getId(),
                                    // For the "As low as" message, in cents
                                    'amount' => (int)round((float)$product->getFinalPrice() * 100)
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }
}

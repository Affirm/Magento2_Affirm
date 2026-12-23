<?php

namespace Astound\Affirm\ViewModel\Express;

use Astound\Affirm\Api\AffirmLoggerInterface;
use Astound\Affirm\Model\Express\ButtonConfig;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Config of the Express Checkout button on the cart page, given to the button component by the cart page itself.
 * It does not come from the minicart, so a theme without the minicart block still gets the button, and a failure
 * here leaves the minicart button alone.
 */
class CartButton implements ArgumentInterface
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
     * The button's config, or an empty array when the button is off or its config cannot be built
     *
     * @return array
     */
    public function getConfig()
    {
        try {
            return $this->buttonConfig->getCartConfig();
        } catch (\Throwable $e) {
            $this->logger->error('Affirm express cart config could not be built', ['exception' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * The page's x-magento-init settings for the button, or an empty string when there is no button to show
     *
     * @return string
     */
    public function getInitJson()
    {
        $config = $this->getConfig();
        if (!$config) {
            return '';
        }

        return json_encode(
            [
                '#affirm-express-cart' => [
                    'Magento_Ui/js/core/app' => [
                        'components' => [
                            'affirm-express-cart' => [
                                'component' => 'Astound_Affirm/js/view/express-button',
                                'location' => 'cart',
                                'expressConfig' => $config
                            ]
                        ]
                    ]
                ]
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }
}

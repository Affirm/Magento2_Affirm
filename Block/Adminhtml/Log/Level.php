<?php
declare(strict_types=1);

namespace Astound\Affirm\Block\Adminhtml\Log;

use Astound\Affirm\Logger\DbHandler;
use Astound\Affirm\Model\Adminhtml\Source\LogLevel;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * The level selector above the Affirm error log grid: the lowest level of Affirm log entry that is stored
 */
class Level extends Template
{
    /**
     * Level used until one is chosen (Warning)
     */
    private const DEFAULT_LEVEL = '300';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var LogLevel
     */
    private $levels;

    /**
     * @param Context $context
     * @param ScopeConfigInterface $scopeConfig
     * @param LogLevel $levels
     * @param array $data
     */
    public function __construct(Context $context, ScopeConfigInterface $scopeConfig, LogLevel $levels, array $data = [])
    {
        parent::__construct($context, $data);
        $this->scopeConfig = $scopeConfig;
        $this->levels = $levels;
    }

    /**
     * @return array [['value' => int, 'label' => Phrase]]
     */
    public function getLevels(): array
    {
        return $this->levels->toOptionArray();
    }

    /**
     * @return string
     */
    public function getCurrentLevel(): string
    {
        $value = $this->scopeConfig->getValue(DbHandler::CONFIG_PATH_LEVEL);

        return is_scalar($value) && ctype_digit((string)$value) ? (string)$value : self::DEFAULT_LEVEL;
    }

    /**
     * @return string
     */
    public function getDeleteAllUrl(): string
    {
        return $this->getUrl('affirm/log/deleteAll');
    }

    /**
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('affirm/log/saveLevel');
    }
}

<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Monolog\Handler\Handler;
use Monolog\Handler\HandlerInterface;
use Monolog\Logger;

/**
 * Makes a log destination configurable in the admin: passes a record to the wrapped handler only when the lowest level
 * set for the destination (a Monolog level number; 0 is off) allows it. The setting is read on every record, so a
 * change applies at once. A new destination is a handler wrapped in this class and added to the Affirm Logger's
 * handlers in di.xml.
 *
 * Works with Monolog 2 (array records) and Monolog 3 (LogRecord, which is ArrayAccess). Logging must never break a
 * request, so a destination that fails is skipped.
 */
class ConfiguredHandler extends Handler
{
    /**
     * @var HandlerInterface
     */
    private $handler;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var string
     */
    private $configPath;

    /**
     * @var int
     */
    private $defaultLevel;

    /**
     * @param HandlerInterface $handler The destination; its own level must not filter (Debug)
     * @param ScopeConfigInterface $scopeConfig
     * @param string $configPath Setting holding the lowest level sent to the destination
     * @param int $defaultLevel The level used when the setting is empty or not a level
     */
    public function __construct(
        HandlerInterface $handler,
        ScopeConfigInterface $scopeConfig,
        string $configPath,
        int $defaultLevel = Logger::WARNING
    ) {
        $this->handler = $handler;
        $this->scopeConfig = $scopeConfig;
        $this->configPath = $configPath;
        $this->defaultLevel = $defaultLevel;
    }

    /**
     * @param array|\Monolog\LogRecord $record
     * @return bool
     */
    public function isHandling($record): bool
    {
        $threshold = $this->getThreshold();

        return $threshold > 0 && (int)$record['level'] >= $threshold && $this->handler->isHandling($record);
    }

    /**
     * Always false, so the record goes on to the other destinations.
     *
     * @param array|\Monolog\LogRecord $record
     * @return bool
     */
    public function handle($record): bool
    {
        if ($this->isHandling($record)) {
            try {
                $this->handler->handle($record);
            } catch (\Throwable $e) {
                // Never let a destination break the calling flow
            }
        }

        return false;
    }

    /**
     * @inheritdoc
     */
    public function close(): void
    {
        $this->handler->close();
    }

    /**
     * @return int A Monolog level number, or 0 for "nothing is sent"
     */
    private function getThreshold(): int
    {
        try {
            $value = $this->scopeConfig->getValue($this->configPath);
        } catch (\Throwable $e) {
            return $this->defaultLevel;
        }
        if (!is_scalar($value) || $value === '' || !ctype_digit((string)$value)) {
            return $this->defaultLevel;
        }

        return (int)$value;
    }
}

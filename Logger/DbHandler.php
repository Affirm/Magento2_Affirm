<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Logger;

/**
 * Persists Affirm log records at or above the level set in the admin (warning by default) to the astound_affirm_log table
 * so merchants can review them in the admin panel.
 *
 * Works with Monolog 2 (array records) and Monolog 3 (LogRecord, which is ArrayAccess).
 * Logging must never break a request, so every failure here is swallowed.
 */
class DbHandler extends AbstractProcessingHandler
{
    /**
     * Admin setting: the lowest level that is stored (a Monolog level number; 0 stores nothing)
     */
    public const CONFIG_PATH_LEVEL = 'payment/affirm_gateway/error_log_level';

    public const MAX_MESSAGE_LENGTH = 65000;
    public const MAX_CONTEXT_LENGTH = 1000000;

    /**
     * Context keys (case-insensitive substrings) whose values are never persisted.
     */
    private const SENSITIVE_KEYS = [
        'password', 'secret', 'token', 'authorization', 'api_key', 'apikey',
        'private_key', 'public_key', 'cvv', 'card_number', 'ssn',
    ];

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var int
     */
    private $defaultLevel;

    /**
     * @param ResourceConnection $resource
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param int $level The level used when the setting is empty or not a level
     * @param bool $bubble
     */
    public function __construct(
        ResourceConnection $resource,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig,
        $level = Logger::WARNING,
        bool $bubble = true
    ) {
        parent::__construct($level, $bubble);
        $this->resource = $resource;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->defaultLevel = (int)$level;
    }

    /**
     * Whether the record is at or above the level set in the admin (Affirm > Error log level), read on every record
     * so a change applies at once.
     *
     * @param array|\Monolog\LogRecord $record
     * @return bool
     */
    public function isHandling($record): bool
    {
        $threshold = $this->getThreshold();

        return $threshold > 0 && (int)$record['level'] >= $threshold;
    }

    /**
     * @return int A Monolog level number, or 0 for "nothing is stored"
     */
    private function getThreshold(): int
    {
        try {
            $value = $this->scopeConfig->getValue(self::CONFIG_PATH_LEVEL);
        } catch (\Throwable $e) {
            // Logging must never break a request: fall back to the default level
            return $this->defaultLevel;
        }
        if (!is_scalar($value) || $value === '' || !ctype_digit((string)$value)) {
            return $this->defaultLevel;
        }

        return (int)$value;
    }

    /**
     * @inheritdoc
     *
     * @param array|\Monolog\LogRecord $record
     */
    protected function write($record): void
    {
        try {
            $connection = $this->resource->getConnection();
            $connection->insert(
                $this->resource->getTableName(\Astound\Affirm\Model\ResourceModel\Log::TABLE),
                [
                    'level' => (string)$record['level_name'],
                    'message' => mb_substr((string)$record['message'], 0, self::MAX_MESSAGE_LENGTH),
                    'context' => $this->encodeContext((array)($record['context'] ?? [])),
                    'store_id' => $this->getStoreId(),
                ]
            );
        } catch (\Throwable $e) {
            // Never let log persistence break the calling flow.
        }
    }

    /**
     * @param array $context
     * @return string|null
     */
    private function encodeContext(array $context): ?string
    {
        if (!$context) {
            return null;
        }
        $json = json_encode(
            $this->redact($context),
            JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($json === false) {
            return null;
        }
        return mb_substr($json, 0, self::MAX_CONTEXT_LENGTH);
    }

    /**
     * @param mixed $value
     * @param int $depth
     * @return mixed
     */
    private function redact($value, int $depth = 0)
    {
        if ($value instanceof \Throwable) {
            return get_class($value) . ': ' . $value->getMessage();
        }
        if (is_object($value)) {
            return '[object ' . get_class($value) . ']';
        }
        if (!is_array($value)) {
            return $value;
        }
        if ($depth > 6) {
            return '[truncated]';
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && $this->isSensitive($key)) {
                $result[$key] = '[redacted]';
                continue;
            }
            $result[$key] = $this->redact($item, $depth + 1);
        }
        return $result;
    }

    /**
     * @param string $key
     * @return bool
     */
    private function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $needle) {
            if (strpos($key, $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return int|null
     */
    private function getStoreId(): ?int
    {
        try {
            return (int)$this->storeManager->getStore()->getId();
        } catch (\Throwable $e) {
            return null;
        }
    }
}

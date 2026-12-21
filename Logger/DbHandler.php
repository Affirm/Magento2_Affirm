<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Logger;

/**
 * Persists Affirm warning-level (and above) log records to the astound_affirm_log table
 * so merchants can review them in the admin panel.
 *
 * Works with Monolog 2 (array records) and Monolog 3 (LogRecord, which is ArrayAccess).
 * Logging must never break a request, so every failure here is swallowed.
 */
class DbHandler extends AbstractProcessingHandler
{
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
     * @param ResourceConnection $resource
     * @param StoreManagerInterface $storeManager
     * @param int $level
     * @param bool $bubble
     */
    public function __construct(
        ResourceConnection $resource,
        StoreManagerInterface $storeManager,
        $level = Logger::WARNING,
        bool $bubble = true
    ) {
        parent::__construct($level, $bubble);
        $this->resource = $resource;
        $this->storeManager = $storeManager;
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

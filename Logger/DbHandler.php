<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Logger;

/**
 * Destination that persists Affirm log records to the astound_affirm_log table so merchants can review them in the
 * admin panel. Which records reach it is set in the admin (ConfiguredHandler); context was redacted before this point.
 *
 * Works with Monolog 2 (array records) and Monolog 3 (LogRecord, which is ArrayAccess).
 * Logging must never break a request, so every failure here is swallowed.
 */
class DbHandler extends AbstractProcessingHandler
{
    /**
     * Admin setting: the lowest level that is stored (a Monolog level number; 0 stores nothing), applied by
     * ConfiguredHandler
     */
    public const CONFIG_PATH_LEVEL = 'payment/affirm_gateway/error_log_level';

    public const MAX_MESSAGE_LENGTH = 65000;
    public const MAX_CONTEXT_LENGTH = 1000000;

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
        $level = Logger::DEBUG,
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
            $this->normalize($context),
            JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($json === false) {
            return null;
        }
        return mb_substr($json, 0, self::MAX_CONTEXT_LENGTH);
    }

    /**
     * Objects cannot be stored as they are: an exception becomes its class and message, other objects their class.
     *
     * @param mixed $value
     * @param int $depth
     * @return mixed
     */
    private function normalize($value, int $depth = 0)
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
            $result[$key] = $this->normalize($item, $depth + 1);
        }

        return $result;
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

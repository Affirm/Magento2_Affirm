<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger\Processor;

/**
 * Replaces the value of every sensitive context key with "[redacted]" before the record reaches any destination,
 * so no destination (a file, the admin database, a third party) ever sees it.
 *
 * Works with Monolog 2 (array records) and Monolog 3 (LogRecord).
 */
class Redactor
{
    /**
     * Context keys (case-insensitive substrings) whose values are never logged.
     */
    private const SENSITIVE_KEYS = [
        'password', 'secret', 'token', 'authorization', 'api_key', 'apikey',
        'private_key', 'public_key', 'cvv', 'card_number', 'ssn',
    ];

    private const MAX_DEPTH = 6;

    /**
     * @param array|\Monolog\LogRecord $record
     * @return array|\Monolog\LogRecord
     */
    public function __invoke($record)
    {
        $context = $this->redact((array)($record['context'] ?? []));
        if ($record instanceof \Monolog\LogRecord) {
            return $record->with(context: $context);
        }
        $record['context'] = $context;

        return $record;
    }

    /**
     * @param mixed $value
     * @param int $depth
     * @return mixed
     */
    private function redact($value, int $depth = 0)
    {
        if (!is_array($value)) {
            // Objects, such as an exception, stay as they are for the destination to format
            return $value;
        }
        if ($depth > self::MAX_DEPTH) {
            return '[truncated]';
        }
        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = is_string($key) && $this->isSensitive($key) ? '[redacted]' : $this->redact($item, $depth + 1);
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
}

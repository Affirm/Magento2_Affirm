<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger;

use Astound\Affirm\Helper\ErrorTracker;
use Monolog\Handler\AbstractProcessingHandler;

/**
 * Destination that sends a record to Affirm's error tracker. Only a record that carries the `affirm_report` context
 * (see AffirmLoggerInterface) is sent; the rest are not for Affirm.
 */
class TrackerHandler extends AbstractProcessingHandler
{
    /**
     * @var ErrorTracker
     */
    private $errorTracker;

    /**
     * @param ErrorTracker $errorTracker
     * @param int $level
     * @param bool $bubble
     */
    public function __construct(ErrorTracker $errorTracker, $level = \Monolog\Logger::DEBUG, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
        $this->errorTracker = $errorTracker;
    }

    /**
     * @param array|\Monolog\LogRecord $record
     * @return bool
     */
    public function isHandling($record): bool
    {
        $context = (array)($record['context'] ?? []);

        return isset($context['affirm_report']) && is_array($context['affirm_report']) && parent::isHandling($record);
    }

    /**
     * @inheritdoc
     *
     * @param array|\Monolog\LogRecord $record
     */
    protected function write($record): void
    {
        $context = (array)$record['context'];
        $report = $context['affirm_report'];
        $exception = $context['exception'] ?? null;
        try {
            $this->errorTracker->logErrorToAffirm(
                transaction_step: (string)($report['transaction_step'] ?? ''),
                error_type: (string)($report['error_type'] ?? ErrorTracker::INTERNAL_SERVER_ERROR),
                error_message: isset($report['error_message']) ? (string)$report['error_message'] : null,
                exception: $exception instanceof \Exception ? $exception : null,
                is_telesales: (bool)($report['is_telesales'] ?? false)
            );
        } catch (\Throwable $e) {
            // Best-effort telemetry, as in ErrorTracker itself
        }
    }
}

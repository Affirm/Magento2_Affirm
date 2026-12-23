<?php
declare(strict_types=1);

namespace Astound\Affirm\Logger;

use Astound\Affirm\Helper\SentryReporter;
use Monolog\Handler\AbstractProcessingHandler;

/**
 * Destination that reports to Affirm's Sentry project. Only a record that carries an exception is reported (what
 * Sentry groups and shows is the exception and its stack trace); the transaction step comes from the `affirm_report`
 * context or, failing that, a `transaction_step` context key.
 */
class SentryHandler extends AbstractProcessingHandler
{
    /**
     * @var SentryReporter
     */
    private $sentryReporter;

    /**
     * @param SentryReporter $sentryReporter
     * @param int $level
     * @param bool $bubble
     */
    public function __construct(SentryReporter $sentryReporter, $level = \Monolog\Logger::DEBUG, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
        $this->sentryReporter = $sentryReporter;
    }

    /**
     * @param array|\Monolog\LogRecord $record
     * @return bool
     */
    public function isHandling($record): bool
    {
        $context = (array)($record['context'] ?? []);

        return ($context['exception'] ?? null) instanceof \Throwable && parent::isHandling($record);
    }

    /**
     * @inheritdoc
     *
     * @param array|\Monolog\LogRecord $record
     */
    protected function write($record): void
    {
        $context = (array)$record['context'];
        $step = $context['affirm_report']['transaction_step'] ?? $context['transaction_step'] ?? '';
        try {
            $this->sentryReporter->captureException($context['exception'], (string)$step);
        } catch (\Throwable $e) {
            // Best-effort telemetry; SentryReporter does not throw either
        }
    }
}

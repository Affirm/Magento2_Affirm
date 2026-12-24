<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Logger;

use Astound\Affirm\Helper\ErrorTracker;
use Astound\Affirm\Logger\TrackerHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class TrackerHandlerTest extends TestCase
{
    public function testARecordWithoutAReportIsNotSent(): void
    {
        $tracker = $this->createMock(ErrorTracker::class);
        $tracker->expects($this->never())->method('logErrorToAffirm');

        (new Logger('test', [new TrackerHandler($tracker)]))->error('plain error', ['uri' => '/x']);
    }

    public function testAReportedRecordIsSentWithItsStepTypeAndException(): void
    {
        $e = new \RuntimeException('down');
        $tracker = $this->createMock(ErrorTracker::class);
        $tracker->expects($this->once())->method('logErrorToAffirm')->with(
            'capture',
            ErrorTracker::INTERNAL_SERVER_ERROR,
            null,
            $e,
            false
        );

        (new Logger('test', [new TrackerHandler($tracker)]))->error('failed', [
            'exception' => $e,
            'affirm_report' => ['transaction_step' => 'capture', 'error_type' => ErrorTracker::INTERNAL_SERVER_ERROR],
        ]);
    }

    public function testTheMessageIsSentWhenTheReportGivesOne(): void
    {
        $tracker = $this->createMock(ErrorTracker::class);
        $tracker->expects($this->once())->method('logErrorToAffirm')->with(
            'void',
            ErrorTracker::TRANSACTION_DECLINED,
            'declined',
            null,
            false
        );

        (new Logger('test', [new TrackerHandler($tracker)]))->error('x', [
            'affirm_report' => [
                'transaction_step' => 'void',
                'error_type' => ErrorTracker::TRANSACTION_DECLINED,
                'error_message' => 'declined',
            ],
        ]);
    }

    public function testAFailingTrackerNeverBreaksTheCaller(): void
    {
        $tracker = $this->createMock(ErrorTracker::class);
        $tracker->method('logErrorToAffirm')->willThrowException(new \RuntimeException('down'));

        (new Logger('test', [new TrackerHandler($tracker)]))->error('x', ['affirm_report' => ['transaction_step' => 'a', 'error_type' => 'b']]);

        $this->addToAssertionCount(1);
    }
}

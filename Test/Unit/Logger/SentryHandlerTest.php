<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Logger;

use Astound\Affirm\Helper\SentryReporter;
use Astound\Affirm\Logger\SentryHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class SentryHandlerTest extends TestCase
{
    public function testARecordWithoutAnExceptionIsNotReported(): void
    {
        $reporter = $this->createMock(SentryReporter::class);
        $reporter->expects($this->never())->method('captureException');

        (new Logger('test', [new SentryHandler($reporter)]))->error('plain', ['uri' => '/x']);
    }

    public function testTheExceptionIsReportedWithTheStepOfTheReport(): void
    {
        $e = new \RuntimeException('down');
        $reporter = $this->createMock(SentryReporter::class);
        $reporter->expects($this->once())->method('captureException')->with($e, 'capture');

        (new Logger('test', [new SentryHandler($reporter)]))->error('failed', [
            'exception' => $e,
            'affirm_report' => ['transaction_step' => 'capture', 'error_type' => 'x'],
        ]);
    }

    public function testTheTransactionStepKeyIsUsedWithoutAReport(): void
    {
        $e = new \RuntimeException('down');
        $reporter = $this->createMock(SentryReporter::class);
        $reporter->expects($this->once())->method('captureException')->with($e, 'confirm');

        (new Logger('test', [new SentryHandler($reporter)]))->error('failed', [
            'exception' => $e,
            'transaction_step' => 'confirm',
        ]);
    }

    public function testAFailingReporterNeverBreaksTheCaller(): void
    {
        $reporter = $this->createMock(SentryReporter::class);
        $reporter->method('captureException')->willThrowException(new \RuntimeException('down'));

        (new Logger('test', [new SentryHandler($reporter)]))->error('x', ['exception' => new \Exception('e')]);

        $this->addToAssertionCount(1);
    }
}

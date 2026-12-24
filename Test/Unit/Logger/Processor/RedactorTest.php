<?php
declare(strict_types=1);

namespace Astound\Affirm\Test\Unit\Logger\Processor;

use Astound\Affirm\Logger\Processor\Redactor;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class RedactorTest extends TestCase
{
    private function logWith(array $context): array
    {
        $handler = new TestHandler();
        $logger = new Logger('test', [$handler], [new Redactor()]);
        $logger->error('boom', $context);
        $record = $handler->getRecords()[0];

        return (array)$record['context'];
    }

    public function testSensitiveKeysAreRedactedAtAnyDepth(): void
    {
        $context = $this->logWith([
            'uri' => '/x',
            'Authorization' => 'Basic abc',
            'request' => ['private_api_key' => 'k', 'nested' => ['card_number' => '4111', 'ok' => 1]],
        ]);

        $this->assertSame('/x', $context['uri']);
        $this->assertSame('[redacted]', $context['Authorization']);
        $this->assertSame('[redacted]', $context['request']['private_api_key']);
        $this->assertSame('[redacted]', $context['request']['nested']['card_number']);
        $this->assertSame(1, $context['request']['nested']['ok']);
    }

    public function testAnExceptionIsLeftForTheDestinationToFormat(): void
    {
        $e = new \RuntimeException('x');

        $this->assertSame($e, $this->logWith(['exception' => $e])['exception']);
    }
}

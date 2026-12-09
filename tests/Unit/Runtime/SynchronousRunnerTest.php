<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime;

use App\Runtime\Swoole\SynchronousRunner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SynchronousRunnerTest extends TestCase
{
    public function testExecutesTasksAndIsolatesExceptions(): void
    {
        $runner = new SynchronousRunner();
        self::assertFalse($runner->isConcurrent());

        $results = $runner->run([
            'ok_task' => static fn (): string => 'value-1',
            'failing_task' => static function (): never {
                throw new RuntimeException('boom');
            },
            'second_ok' => static fn (): int => 42,
        ]);

        self::assertTrue($results['ok_task']['ok']);
        self::assertSame('value-1', $results['ok_task']['value']);
        self::assertNull($results['ok_task']['error']);

        self::assertFalse($results['failing_task']['ok']);
        self::assertNull($results['failing_task']['value']);
        self::assertSame('boom', $results['failing_task']['error']);

        self::assertTrue($results['second_ok']['ok']);
        self::assertSame(42, $results['second_ok']['value']);
    }
}

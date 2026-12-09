<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Contracts\ConcurrencyRunnerInterface;
use Throwable;

/**
 * Sequential fallback for non-coroutine runtimes (PHP-FPM and unit tests).
 */
final readonly class SynchronousRunner implements ConcurrencyRunnerInterface
{
    public function run(array $tasks, float $timeoutSeconds = 2.0): array
    {
        $results = [];
        $deadline = microtime(true) + max(0.05, $timeoutSeconds);

        foreach ($tasks as $name => $task) {
            if (microtime(true) > $deadline) {
                $results[$name] = [
                    'ok' => false,
                    'value' => null,
                    'error' => sprintf('Task "%s" skipped: overall timeout %.2fs exceeded', $name, $timeoutSeconds),
                    'duration_ms' => 0.0,
                ];
                continue;
            }

            $start = hrtime(true);
            try {
                $value = $task();
                $results[$name] = [
                    'ok' => true,
                    'value' => $value,
                    'error' => null,
                    'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 3),
                ];
            } catch (Throwable $e) {
                $results[$name] = [
                    'ok' => false,
                    'value' => null,
                    'error' => $e->getMessage(),
                    'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 3),
                ];
            }
        }

        return $results;
    }

    public function isConcurrent(): bool
    {
        return false;
    }
}

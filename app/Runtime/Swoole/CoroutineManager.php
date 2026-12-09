<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Contracts\ConcurrencyRunnerInterface;
use OpenSwoole\Coroutine;
use OpenSwoole\Coroutine\Channel;
use Throwable;

/**
 * Coroutine-backed concurrent task runner for OpenSwoole.
 * Executes independent I/O tasks in parallel child coroutines with a strict overall timeout.
 */
final readonly class CoroutineManager implements ConcurrencyRunnerInterface
{
    public function run(array $tasks, float $timeoutSeconds = 2.0): array
    {
        if ($tasks === []) {
            return [];
        }

        $count = count($tasks);
        $channel = new Channel($count);
        $deadline = microtime(true) + max(0.05, $timeoutSeconds);

        foreach ($tasks as $name => $task) {
            Coroutine::create(static function () use ($name, $task, $channel): void {
                $start = hrtime(true);
                try {
                    $value = $task();
                    $durationMs = round((hrtime(true) - $start) / 1_000_000, 3);
                    $channel->push([
                        'name' => $name,
                        'ok' => true,
                        'value' => $value,
                        'error' => null,
                        'duration_ms' => $durationMs,
                    ]);
                } catch (Throwable $e) {
                    $durationMs = round((hrtime(true) - $start) / 1_000_000, 3);
                    $channel->push([
                        'name' => $name,
                        'ok' => false,
                        'value' => null,
                        'error' => $e->getMessage(),
                        'duration_ms' => $durationMs,
                    ]);
                }
            });
        }

        $results = [];
        for ($i = 0; $i < $count; ++$i) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0.0) {
                break;
            }

            /** @var array{name: string, ok: bool, value: mixed, error: ?string, duration_ms: float}|false $item */
            $item = $channel->pop($remaining);
            if ($item === false) {
                break;
            }

            $results[$item['name']] = [
                'ok' => $item['ok'],
                'value' => $item['value'],
                'error' => $item['error'],
                'duration_ms' => $item['duration_ms'],
            ];
        }

        foreach (array_keys($tasks) as $name) {
            if (!isset($results[$name])) {
                $results[$name] = [
                    'ok' => false,
                    'value' => null,
                    'error' => sprintf('Task "%s" timed out after %.2fs', $name, $timeoutSeconds),
                    'duration_ms' => round($timeoutSeconds * 1000, 3),
                ];
            }
        }

        $channel->close();

        return $results;
    }

    public function isConcurrent(): bool
    {
        return true;
    }
}

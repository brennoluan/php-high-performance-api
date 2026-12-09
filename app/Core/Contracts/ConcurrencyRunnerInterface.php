<?php

declare(strict_types=1);

namespace App\Core\Contracts;

interface ConcurrencyRunnerInterface
{
    /**
     * Execute named independent I/O tasks concurrently (coroutine-backed in OpenSwoole,
     * sequential fallback in PHP-FPM).
     *
     * @param array<string, callable(): mixed> $tasks
     * @return array<string, array{ok: bool, value: mixed, error: ?string, duration_ms: float}>
     */
    public function run(array $tasks, float $timeoutSeconds = 2.0): array;

    public function isConcurrent(): bool;
}

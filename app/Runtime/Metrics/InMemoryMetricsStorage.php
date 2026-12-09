<?php

declare(strict_types=1);

namespace App\Runtime\Metrics;

/**
 * Process-local in-memory metrics storage for unit tests and PHP-FPM baseline.
 * Multi-worker OpenSwoole servers use SwooleTableMetricsStorage backed by shared memory.
 */
final class InMemoryMetricsStorage implements MetricsStorageInterface
{
    /** @var array<string, float> */
    private array $values = [];

    public function increment(string $key, float $delta = 1.0): void
    {
        $this->values[$key] = ($this->values[$key] ?? 0.0) + $delta;
    }

    public function set(string $key, float $value): void
    {
        $this->values[$key] = $value;
    }

    public function get(string $key): float
    {
        return $this->values[$key] ?? 0.0;
    }

    public function all(): array
    {
        return $this->values;
    }
}

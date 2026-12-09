<?php

declare(strict_types=1);

namespace App\Runtime\Metrics;

interface MetricsStorageInterface
{
    public function increment(string $key, float $delta = 1.0): void;

    public function set(string $key, float $value): void;

    public function get(string $key): float;

    /**
     * @return array<string, float>
     */
    public function all(): array;
}

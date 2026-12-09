<?php

declare(strict_types=1);

namespace App\Core\Contracts;

interface MetricsRegistryInterface
{
    /**
     * @param array<string, string> $labels
     */
    public function incrementCounter(string $name, array $labels = [], float $value = 1.0): void;

    /**
     * @param array<string, string> $labels
     */
    public function setGauge(string $name, float $value, array $labels = []): void;

    /**
     * @param array<string, string> $labels
     */
    public function incrementGauge(string $name, array $labels = [], float $delta = 1.0): void;

    /**
     * @param array<string, string> $labels
     */
    public function decrementGauge(string $name, array $labels = [], float $delta = 1.0): void;

    /**
     * @param array<string, string> $labels
     */
    public function observeHistogram(string $name, float $value, array $labels = []): void;

    public function renderPrometheus(): string;
}

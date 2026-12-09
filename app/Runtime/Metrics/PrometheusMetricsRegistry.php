<?php

declare(strict_types=1);

namespace App\Runtime\Metrics;

use App\Core\Contracts\MetricsRegistryInterface;

/**
 * Prometheus-compatible metrics registry enforcing strictly bounded labels
 * and low-overhead atomic storage updates.
 */
final class PrometheusMetricsRegistry implements MetricsRegistryInterface
{
    /**
     * Allowlisted metric definitions with type, help, allowed label keys, and optional histogram buckets.
     *
     * @var array<string, array{type: 'counter'|'gauge'|'histogram', help: string, labels: list<string>, buckets?: list<float>}>
     */
    private const array DEFINITIONS = [
        'http_requests_total' => [
            'type' => 'counter',
            'help' => 'Total number of HTTP requests handled.',
            'labels' => ['method', 'route', 'status'],
        ],
        'http_request_duration_seconds' => [
            'type' => 'histogram',
            'help' => 'HTTP request latency distribution in seconds.',
            'labels' => ['method', 'route'],
            'buckets' => [0.001, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0],
        ],
        'http_requests_in_flight' => [
            'type' => 'gauge',
            'help' => 'Current number of in-flight HTTP requests.',
            'labels' => [],
        ],
        'http_request_errors_total' => [
            'type' => 'counter',
            'help' => 'Total number of HTTP 4xx and 5xx responses.',
            'labels' => ['method', 'route', 'status_class'],
        ],
        'swoole_workers' => [
            'type' => 'gauge',
            'help' => 'Configured number of OpenSwoole HTTP worker processes.',
            'labels' => [],
        ],
        'swoole_coroutines_active' => [
            'type' => 'gauge',
            'help' => 'Current number of active OpenSwoole coroutines.',
            'labels' => [],
        ],
        'swoole_coroutines_max' => [
            'type' => 'gauge',
            'help' => 'Peak or configured maximum OpenSwoole coroutines.',
            'labels' => [],
        ],
        'database_connections_active' => [
            'type' => 'gauge',
            'help' => 'Active borrowed database connections per worker.',
            'labels' => ['worker'],
        ],
        'database_connections_idle' => [
            'type' => 'gauge',
            'help' => 'Idle database connections waiting in pool per worker.',
            'labels' => ['worker'],
        ],
        'database_pool_wait_seconds' => [
            'type' => 'histogram',
            'help' => 'Time spent waiting to acquire a database connection from the pool.',
            'labels' => [],
            'buckets' => [0.0005, 0.001, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0],
        ],
        'database_query_duration_seconds' => [
            'type' => 'histogram',
            'help' => 'Database query execution duration in seconds.',
            'labels' => ['operation'],
            'buckets' => [0.0005, 0.001, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0],
        ],
        'redis_connections_active' => [
            'type' => 'gauge',
            'help' => 'Active borrowed Redis connections per worker.',
            'labels' => ['worker'],
        ],
        'redis_cache_hits_total' => [
            'type' => 'counter',
            'help' => 'Total number of Redis cache hits.',
            'labels' => ['cache'],
        ],
        'redis_cache_misses_total' => [
            'type' => 'counter',
            'help' => 'Total number of Redis cache misses.',
            'labels' => ['cache'],
        ],
        'php_memory_usage_bytes' => [
            'type' => 'gauge',
            'help' => 'Current PHP memory usage in bytes per worker.',
            'labels' => ['worker'],
        ],
        'php_memory_peak_bytes' => [
            'type' => 'gauge',
            'help' => 'Peak PHP memory usage in bytes per worker.',
            'labels' => ['worker'],
        ],
    ];

    /**
     * @var ?callable(): void
     */
    private $beforeRenderHook;

    /**
     * @param ?callable(): void $beforeRenderHook
     */
    public function __construct(
        private readonly MetricsStorageInterface $storage,
        ?callable $beforeRenderHook = null,
    ) {
        $this->beforeRenderHook = $beforeRenderHook;
    }

    public function incrementCounter(string $name, array $labels = [], float $value = 1.0): void
    {
        if (!isset(self::DEFINITIONS[$name]) || self::DEFINITIONS[$name]['type'] !== 'counter') {
            return;
        }

        $key = $this->encodeKey($name, $this->filterLabels($name, $labels));
        $this->storage->increment($key, $value);
    }

    public function setGauge(string $name, float $value, array $labels = []): void
    {
        if (!isset(self::DEFINITIONS[$name]) || self::DEFINITIONS[$name]['type'] !== 'gauge') {
            return;
        }

        $key = $this->encodeKey($name, $this->filterLabels($name, $labels));
        $this->storage->set($key, $value);
    }

    public function incrementGauge(string $name, array $labels = [], float $delta = 1.0): void
    {
        if (!isset(self::DEFINITIONS[$name]) || self::DEFINITIONS[$name]['type'] !== 'gauge') {
            return;
        }

        $key = $this->encodeKey($name, $this->filterLabels($name, $labels));
        $this->storage->increment($key, $delta);
    }

    public function decrementGauge(string $name, array $labels = [], float $delta = 1.0): void
    {
        $this->incrementGauge($name, $labels, -$delta);
    }

    public function observeHistogram(string $name, float $value, array $labels = []): void
    {
        if (!isset(self::DEFINITIONS[$name]) || self::DEFINITIONS[$name]['type'] !== 'histogram') {
            return;
        }

        $filtered = $this->filterLabels($name, $labels);
        $buckets = self::DEFINITIONS[$name]['buckets'] ?? [];

        foreach ($buckets as $bucket) {
            $bucketLabels = $filtered;
            $bucketLabels['le'] = $this->formatFloat($bucket);
            $bucketKey = $this->encodeKey($name . '_bucket', $bucketLabels);
            $this->storage->increment($bucketKey, $value <= $bucket ? 1.0 : 0.0);
        }

        $infLabels = $filtered;
        $infLabels['le'] = '+Inf';
        $this->storage->increment($this->encodeKey($name . '_bucket', $infLabels), 1.0);
        $this->storage->increment($this->encodeKey($name . '_sum', $filtered), $value);
        $this->storage->increment($this->encodeKey($name . '_count', $filtered), 1.0);
    }

    public function renderPrometheus(): string
    {
        if ($this->beforeRenderHook !== null) {
            ($this->beforeRenderHook)();
        }

        $all = $this->storage->all();
        $grouped = [];

        foreach ($all as $encodedKey => $val) {
            [$sampleName, $labels] = $this->decodeKey($encodedKey);
            $family = $this->familyName($sampleName);
            $grouped[$family][] = [
                'sample' => $sampleName,
                'labels' => $labels,
                'value' => $val,
            ];
        }

        $lines = [];
        foreach (self::DEFINITIONS as $name => $def) {
            $lines[] = sprintf('# HELP %s %s', $name, $def['help']);
            $lines[] = sprintf('# TYPE %s %s', $name, $def['type']);

            $samples = $grouped[$name] ?? [];
            if ($samples === [] && $def['labels'] === [] && $def['type'] !== 'histogram') {
                $lines[] = sprintf('%s 0', $name);
                continue;
            }

            usort($samples, static function (array $a, array $b): int {
                $cmp = strcmp($a['sample'], $b['sample']);
                if ($cmp !== 0) {
                    return $cmp;
                }

                if (isset($a['labels']['le'], $b['labels']['le'])) {
                    if ($a['labels']['le'] === '+Inf') {
                        return 1;
                    }
                    if ($b['labels']['le'] === '+Inf') {
                        return -1;
                    }

                    return ((float) $a['labels']['le']) <=> ((float) $b['labels']['le']);
                }

                return strcmp(implode(',', $a['labels']), implode(',', $b['labels']));
            });

            foreach ($samples as $sample) {
                $labelStr = $this->formatLabels($sample['labels']);
                $lines[] = sprintf('%s%s %s', $sample['sample'], $labelStr, $this->formatFloat($sample['value']));
            }
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, string> $labels
     * @return array<string, string>
     */
    private function filterLabels(string $name, array $labels): array
    {
        $allowed = self::DEFINITIONS[$name]['labels'];
        $filtered = [];

        foreach ($allowed as $key) {
            $raw = $labels[$key] ?? 'unknown';
            // Enforce strict bounded length & safe characters to prevent cardinality/injection issues
            $clean = substr(preg_replace('/[^A-Za-z0-9_\/\-{}.:+]/', '_', $raw) ?? 'unknown', 0, 64);
            $filtered[$key] = $clean === '' ? 'unknown' : $clean;
        }

        return $filtered;
    }

    /**
     * @param array<string, string> $labels
     */
    private function encodeKey(string $sampleName, array $labels): string
    {
        if ($labels === []) {
            return $sampleName;
        }

        $parts = [];
        foreach ($labels as $k => $v) {
            $parts[] = $k . '=' . $v;
        }

        return $sampleName . '|' . implode(';', $parts);
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function decodeKey(string $key): array
    {
        $pos = strpos($key, '|');
        if ($pos === false) {
            return [$key, []];
        }

        $sampleName = substr($key, 0, $pos);
        $rawLabels = substr($key, $pos + 1);
        $labels = [];

        foreach (explode(';', $rawLabels) as $pair) {
            $eq = strpos($pair, '=');
            if ($eq === false) {
                continue;
            }
            $labels[substr($pair, 0, $eq)] = substr($pair, $eq + 1);
        }

        return [$sampleName, $labels];
    }

    private function familyName(string $sampleName): string
    {
        foreach (['_bucket', '_sum', '_count'] as $suffix) {
            if (str_ends_with($sampleName, $suffix)) {
                $candidate = substr($sampleName, 0, -strlen($suffix));
                if (isset(self::DEFINITIONS[$candidate])) {
                    return $candidate;
                }
            }
        }

        return $sampleName;
    }

    /**
     * @param array<string, string> $labels
     */
    private function formatLabels(array $labels): string
    {
        if ($labels === []) {
            return '';
        }

        $pairs = [];
        foreach ($labels as $k => $v) {
            $escaped = str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $v);
            $pairs[] = sprintf('%s="%s"', $k, $escaped);
        }

        return '{' . implode(',', $pairs) . '}';
    }

    private function formatFloat(float $value): string
    {
        if (abs($value - round($value)) < 1e-12 && abs($value) < 1e15) {
            return (string) (int) round($value);
        }

        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }
}

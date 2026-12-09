#!/usr/bin/env php
<?php

declare(strict_types=1);

$resultsDir = dirname(__DIR__) . '/benchmarks/results/latest';
if (!is_dir($resultsDir)) {
    fwrite(STDERR, "No benchmark results found. Run 'make benchmark-compare' first.\n");
    exit(1);
}

$files = glob($resultsDir . '/*_rep*.json');
if ($files === false || $files === []) {
    fwrite(STDERR, "No scenario JSON files found in {$resultsDir}.\n");
    exit(1);
}

sort($files);
printf("%-12s %-28s %10s %10s %10s %10s %8s\n", 'RUNTIME', 'SCENARIO', 'RPS', 'p50(ms)', 'p95(ms)', 'p99(ms)', 'ERR%');
echo str_repeat('-', 96) . "\n";

foreach ($files as $file) {
    if (str_ends_with($file, '_stats.json')) {
        continue;
    }

    $raw = file_get_contents($file);
    if ($raw === false) {
        continue;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        continue;
    }

    $lat = is_array($data['latency_ms'] ?? null) ? $data['latency_ms'] : [];
    printf(
        "%-12s %-28s %10.1f %10.2f %10.2f %10.2f %7.2f%%\n",
        is_string($data['runtime'] ?? null) ? $data['runtime'] : 'unknown',
        is_string($data['scenario'] ?? null) ? $data['scenario'] : basename($file),
        is_numeric($data['rps'] ?? null) ? (float) $data['rps'] : 0.0,
        is_numeric($lat['p50'] ?? null) ? (float) $lat['p50'] : 0.0,
        is_numeric($lat['p95'] ?? null) ? (float) $lat['p95'] : 0.0,
        is_numeric($lat['p99'] ?? null) ? (float) $lat['p99'] : 0.0,
        (is_numeric($data['error_rate'] ?? null) ? (float) $data['error_rate'] : 0.0) * 100.0,
    );
}

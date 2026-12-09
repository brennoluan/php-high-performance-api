<?php

declare(strict_types=1);

namespace App\Application\Actions;

/**
 * Deterministic payload generator for Scenario B (JSON generation and serialization benchmark).
 */
final readonly class BenchmarkJsonAction
{
    /**
     * @return array<string, mixed>
     */
    public function execute(int $count = 100): array
    {
        $size = max(1, min(500, $count));
        $items = [];

        for ($i = 1; $i <= $size; ++$i) {
            $items[] = [
                'id' => $i,
                'sku' => sprintf('BENCH-%05d', $i),
                'name' => sprintf('Benchmark Item #%d', $i),
                'price_cents' => 1999 + ($i * 100),
                'in_stock' => ($i % 5) !== 0,
                'tags' => ['php85', 'openswoole', 'benchmark', 'tier-' . ($i % 4)],
                'metrics' => [
                    'score' => round(fmod($i * 1.37, 100.0), 2),
                    'rank' => $size - $i + 1,
                ],
            ];
        }

        return [
            'count' => $size,
            'runtime' => extension_loaded('openswoole') && PHP_SAPI === 'cli' ? 'openswoole' : PHP_SAPI,
            'php_version' => PHP_VERSION,
            'items' => $items,
        ];
    }
}

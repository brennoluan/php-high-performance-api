<?php

declare(strict_types=1);

namespace Tests\Performance;

use PHPUnit\Framework\TestCase;

final class ConcurrencySpeedupSmokeTest extends TestCase
{
    public function testConcurrentDashboardExecutesFasterThanSumOfBranches(): void
    {
        $envUrl = getenv('TEST_API_BASE_URL');
        $baseUrl = is_string($envUrl) && $envUrl !== '' ? rtrim($envUrl, '/') : 'http://nginx';

        $raw = @file_get_contents($baseUrl . '/api/v1/dashboard/concurrent');
        if ($raw === false) {
            self::markTestSkipped('Live API is not reachable for performance smoke test.');
        }

        $decoded = json_decode($raw, true);
        self::assertIsArray($decoded);
        /** @var array<string, mixed> $data */
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        self::assertSame('concurrent_coroutines', $data['mode'] ?? null);

        $totalMs = is_numeric($data['execution_ms'] ?? null) ? (float) $data['execution_ms'] : 9999.0;
        /** @var array<string, array{ok: bool, duration_ms: float}> $branches */
        $branches = is_array($data['branches'] ?? null) ? $data['branches'] : [];

        $sumOfBranchesMs = 0.0;
        foreach ($branches as $branch) {
            self::assertTrue($branch['ok']);
            $sumOfBranchesMs += $branch['duration_ms'];
        }

        // Because two 20ms upstream HTTP calls + 4 MySQL queries + 1 Redis op run in parallel,
        // wall-clock execution_ms must be strictly less than the sequential sum of branches.
        self::assertLessThan($sumOfBranchesMs, $totalMs);
    }
}

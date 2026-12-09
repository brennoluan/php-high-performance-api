<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Core\Contracts\CacheInterface;
use App\Core\Contracts\ConcurrencyRunnerInterface;
use App\Core\Support\Config;
use App\Domain\Interfaces\OrderRepositoryInterface;
use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Infrastructure\Http\AsyncHttpClient;

/**
 * Concurrent I/O dashboard aggregation:
 * Fans out independent MySQL queries, Redis operations, and external HTTP calls concurrently
 * using OpenSwoole coroutines (or falls back sequentially in PHP-FPM).
 */
final readonly class GetConcurrentDashboardAction
{
    public function __construct(
        private ConcurrencyRunnerInterface $runner,
        private UserRepositoryInterface $users,
        private ProductRepositoryInterface $products,
        private OrderRepositoryInterface $orders,
        private CacheInterface $cache,
        private AsyncHttpClient $httpClient,
        private Config $config,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function execute(): array
    {
        $start = hrtime(true);
        $baseUrl = rtrim($this->config->string('app.mock_upstream_url', 'http://mock-upstream:8082'), '/');
        $timeout = $this->config->float('app.mock_upstream_timeout', 1.5);

        $results = $this->runner->run([
            'active_users' => fn (): int => $this->users->countActive(),
            'active_products' => fn (): int => $this->products->countActive(),
            'order_summary' => fn (): array => $this->orders->summaryMetrics(),
            'recent_orders' => fn (): array => array_map(static fn ($o): array => $o->toArray(), $this->orders->recent(5)),
            'redis_views' => fn (): int => $this->cache->increment('dashboard:concurrent_views', 1, 3600),
            'upstream_fx' => fn (): array => $this->httpClient->getJson($baseUrl . '/rates?delay_ms=20', $timeout),
            'upstream_inventory' => fn (): array => $this->httpClient->getJson($baseUrl . '/inventory?delay_ms=20', $timeout),
        ], $timeout + 0.5);

        return [
            'mode' => $this->runner->isConcurrent() ? 'concurrent_coroutines' : 'sequential_fallback',
            'execution_ms' => round((hrtime(true) - $start) / 1_000_000, 3),
            'branches' => [
                'mysql_active_users' => $results['active_users'],
                'mysql_active_products' => $results['active_products'],
                'mysql_order_summary' => $results['order_summary'],
                'mysql_recent_orders' => $results['recent_orders'],
                'redis_views' => $results['redis_views'],
                'http_upstream_fx' => $results['upstream_fx'],
                'http_upstream_inventory' => $results['upstream_inventory'],
            ],
        ];
    }
}

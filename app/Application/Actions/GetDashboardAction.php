<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Core\Contracts\CacheInterface;
use App\Core\Support\Config;
use App\Domain\Interfaces\OrderRepositoryInterface;
use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Infrastructure\Http\AsyncHttpClient;
use Throwable;

/**
 * Sequential dashboard aggregation baseline: runs MySQL, Redis, and mock upstream HTTP one after another.
 */
final readonly class GetDashboardAction
{
    public function __construct(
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

        $activeUsers = $this->users->countActive();
        $activeProducts = $this->products->countActive();
        $orderSummary = $this->orders->summaryMetrics();
        $recentOrders = array_map(static fn ($o): array => $o->toArray(), $this->orders->recent(5));

        $cacheViews = $this->cache->increment('dashboard:views', 1, 3600);

        $upstream = null;
        $upstreamError = null;
        try {
            $url = rtrim($this->config->string('app.mock_upstream_url', 'http://mock-upstream:8082'), '/') . '/rates?delay_ms=20';
            $upstream = $this->httpClient->getJson($url, $this->config->float('app.mock_upstream_timeout', 1.5));
        } catch (Throwable $e) {
            $upstreamError = $e->getMessage();
        }

        return [
            'mode' => 'sequential',
            'execution_ms' => round((hrtime(true) - $start) / 1_000_000, 3),
            'metrics' => [
                'active_users' => $activeUsers,
                'active_products' => $activeProducts,
                'orders' => $orderSummary,
                'dashboard_views' => $cacheViews,
            ],
            'recent_orders' => $recentOrders,
            'upstream' => [
                'ok' => $upstreamError === null,
                'data' => $upstream,
                'error' => $upstreamError,
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Metrics;

use App\Runtime\Metrics\InMemoryMetricsStorage;
use App\Runtime\Metrics\PrometheusMetricsRegistry;
use PHPUnit\Framework\TestCase;

final class PrometheusMetricsRegistryTest extends TestCase
{
    public function testRendersCountersGaugesHistogramsAndStripsUnallowedLabels(): void
    {
        $registry = new PrometheusMetricsRegistry(new InMemoryMetricsStorage());

        $registry->incrementCounter('http_requests_total', [
            'method' => 'GET',
            'route' => '/api/v1/users/{id}',
            'status' => '200',
            'user_id' => '99999', // must be dropped for bounded cardinality
        ]);

        $registry->observeHistogram('http_request_duration_seconds', 0.015, [
            'method' => 'GET',
            'route' => '/api/v1/users/{id}',
        ]);

        $registry->setGauge('swoole_workers', 4.0);

        $output = $registry->renderPrometheus();

        self::assertStringContainsString('http_requests_total{method="GET",route="/api/v1/users/{id}",status="200"} 1', $output);
        self::assertStringNotContainsString('user_id', $output);
        self::assertStringContainsString('http_request_duration_seconds_bucket{method="GET",route="/api/v1/users/{id}",le="0.01"} 0', $output);
        self::assertStringContainsString('http_request_duration_seconds_bucket{method="GET",route="/api/v1/users/{id}",le="0.025"} 1', $output);
        self::assertStringContainsString('http_request_duration_seconds_bucket{method="GET",route="/api/v1/users/{id}",le="+Inf"} 1', $output);
        self::assertStringContainsString('http_request_duration_seconds_count{method="GET",route="/api/v1/users/{id}"} 1', $output);
        self::assertStringContainsString('swoole_workers 4', $output);
    }
}

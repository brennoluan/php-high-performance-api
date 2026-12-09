<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Contracts\MetricsRegistryInterface;
use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;

final readonly class MetricsMiddleware implements MiddlewareInterface
{
    public function __construct(
        private MetricsRegistryInterface $metrics,
        private bool $enabled = true,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (!$this->enabled || $request->path === '/metrics') {
            return $handler->handle($request);
        }

        $routeAttr = $request->attribute('route_pattern', '__unmatched__');
        $rawRoute = is_string($routeAttr) ? $routeAttr : '__unmatched__';
        $route = (string) preg_replace('/\{(\w+):[^}]+\}/', '{$1}', $rawRoute);
        $method = $request->method;

        $this->metrics->incrementGauge('http_requests_in_flight');
        $start = hrtime(true);

        try {
            $response = $handler->handle($request);
        } finally {
            $this->metrics->decrementGauge('http_requests_in_flight');
        }

        $durationSeconds = (hrtime(true) - $start) / 1_000_000_000;
        $status = (string) $response->status->value;
        $statusClass = $response->status->statusClass();

        $this->metrics->incrementCounter('http_requests_total', [
            'method' => $method,
            'route' => $route,
            'status' => $status,
        ]);

        $this->metrics->observeHistogram('http_request_duration_seconds', $durationSeconds, [
            'method' => $method,
            'route' => $route,
        ]);

        if ($response->status->value >= 400) {
            $this->metrics->incrementCounter('http_request_errors_total', [
                'method' => $method,
                'route' => $route,
                'status_class' => $statusClass,
            ]);
        }

        return $response;
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use Psr\Log\LoggerInterface;

final readonly class RequestLoggingMiddleware implements MiddlewareInterface
{
    public function __construct(
        private LoggerInterface $logger,
        private bool $enabled = true,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (!$this->enabled || $request->path === '/metrics' || $request->path === '/health') {
            return $handler->handle($request);
        }

        $start = hrtime(true);
        $response = $handler->handle($request);
        $durationMs = (hrtime(true) - $start) / 1_000_000;

        $route = $request->attribute('route_pattern', '__unmatched__');

        $this->logger->info('http_request', [
            'request_id' => $request->requestId,
            'method' => $request->method,
            'route' => is_string($route) ? $route : '__unmatched__',
            'status' => $response->status->value,
            'duration_ms' => round($durationMs, 3),
            'client_ip' => $request->clientIp,
        ]);

        return $response;
    }
}

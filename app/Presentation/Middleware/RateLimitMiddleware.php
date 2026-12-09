<?php

declare(strict_types=1);

namespace App\Presentation\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Exceptions\TooManyRequestsException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Infrastructure\Cache\RedisRateLimiter;
use App\Infrastructure\Security\AuthContext;

final readonly class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private RedisRateLimiter $limiter,
        private bool $enabled = true,
        private int $maxRequests = 120,
        private int $windowSeconds = 60,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (!$this->enabled) {
            return $handler->handle($request);
        }

        $auth = $request->attribute(AuthenticationMiddleware::AUTH_ATTRIBUTE);
        $subject = $auth instanceof AuthContext
            ? 'user:' . $auth->userId
            : 'ip:' . $request->clientIp;

        $routeAttr = $request->attribute('route_pattern', $request->path);
        $route = is_string($routeAttr) ? $routeAttr : $request->path;

        $state = $this->limiter->attempt($subject . ':' . $route, $this->maxRequests, $this->windowSeconds);

        if (!$state['allowed']) {
            throw new TooManyRequestsException($state['reset_after']);
        }

        $response = $handler->handle($request);

        return $response->withHeaders([
            'X-RateLimit-Limit' => (string) $state['limit'],
            'X-RateLimit-Remaining' => (string) $state['remaining'],
            'X-RateLimit-Reset' => (string) $state['reset_after'],
        ]);
    }
}

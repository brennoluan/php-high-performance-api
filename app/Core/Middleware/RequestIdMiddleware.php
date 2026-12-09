<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;

final readonly class RequestIdMiddleware implements MiddlewareInterface
{
    private const int MAX_LENGTH = 64;

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $requestId = $request->requestId;
        if (
            $requestId === ''
            || strlen($requestId) > self::MAX_LENGTH
            || preg_match('/^[A-Za-z0-9._-]+$/', $requestId) !== 1
        ) {
            $requestId = bin2hex(random_bytes(16));
        }

        $request = $request->withRequestId($requestId);
        $response = $handler->handle($request);

        return $response->withHeader('X-Request-ID', $requestId);
    }
}

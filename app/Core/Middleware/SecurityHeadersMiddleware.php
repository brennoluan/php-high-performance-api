<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;

final readonly class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $response = $handler->handle($request);

        return $response->withHeaders([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        ]);
    }
}

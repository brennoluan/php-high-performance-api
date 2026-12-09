<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Http\HttpStatus;
use App\Core\Http\Request;
use App\Core\Http\Response;

final readonly class CorsMiddleware implements MiddlewareInterface
{
    /**
     * @param list<string> $allowedOrigins
     * @param list<string> $allowedMethods
     * @param list<string> $allowedHeaders
     */
    public function __construct(
        private array $allowedOrigins = ['*'],
        private array $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        private array $allowedHeaders = ['Content-Type', 'Authorization', 'X-Request-ID'],
        private int $maxAge = 600,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $origin = $request->header('origin');
        $allowOrigin = $this->resolveOrigin($origin);

        if ($request->method === 'OPTIONS') {
            $headers = [
                'Access-Control-Allow-Methods' => implode(', ', $this->allowedMethods),
                'Access-Control-Allow-Headers' => implode(', ', $this->allowedHeaders),
                'Access-Control-Max-Age' => (string) $this->maxAge,
            ];
            if ($allowOrigin !== null) {
                $headers['Access-Control-Allow-Origin'] = $allowOrigin;
                $headers['Vary'] = 'Origin';
            }

            return new Response('', HttpStatus::NO_CONTENT, $headers);
        }

        $response = $handler->handle($request);

        if ($allowOrigin === null) {
            return $response;
        }

        return $response->withHeaders([
            'Access-Control-Allow-Origin' => $allowOrigin,
            'Vary' => 'Origin',
        ]);
    }

    private function resolveOrigin(?string $origin): ?string
    {
        if ($origin === null || $origin === '') {
            return in_array('*', $this->allowedOrigins, true) ? '*' : null;
        }

        if (in_array('*', $this->allowedOrigins, true)) {
            return '*';
        }

        return in_array($origin, $this->allowedOrigins, true) ? $origin : null;
    }
}

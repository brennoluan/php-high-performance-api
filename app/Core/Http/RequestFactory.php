<?php

declare(strict_types=1);

namespace App\Core\Http;

final readonly class RequestFactory
{
    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, string> $headers
     */
    public static function fromRaw(
        string $method,
        string $uri,
        array $queryParams = [],
        array $headers = [],
        string $rawBody = '',
        string $remoteAddr = '127.0.0.1',
    ): Request {
        $path = parse_url($uri, PHP_URL_PATH);
        $normalizedPath = is_string($path) && $path !== '' ? $path : '/';
        if ($normalizedPath !== '/' && str_ends_with($normalizedPath, '/')) {
            $normalizedPath = rtrim($normalizedPath, '/');
        }

        $clientIp = self::resolveClientIp($headers, $remoteAddr);
        $requestId = self::resolveHeader($headers, 'x-request-id') ?? '';

        return new Request(
            method: strtoupper($method),
            path: $normalizedPath,
            uri: $uri,
            queryParams: $queryParams,
            headers: $headers,
            rawBody: $rawBody,
            clientIp: $clientIp,
            requestId: $requestId,
        );
    }

    /**
     * Build a Request from PHP-FPM / standard SAPI superglobals.
     */
    public static function fromGlobals(): Request
    {
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
            ? $_SERVER['REQUEST_METHOD']
            : 'GET';

        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
            ? $_SERVER['REQUEST_URI']
            : '/';

        $remoteAddr = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? $_SERVER['REMOTE_ADDR']
            : '127.0.0.1';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$headerName] = $value;
            } elseif ($key === 'CONTENT_TYPE') {
                $headers['content-type'] = $value;
            } elseif ($key === 'CONTENT_LENGTH') {
                $headers['content-length'] = $value;
            }
        }

        $rawBody = file_get_contents('php://input');

        /** @var array<string, mixed> $query */
        $query = $_GET;

        return self::fromRaw(
            method: $method,
            uri: $uri,
            queryParams: $query,
            headers: $headers,
            rawBody: is_string($rawBody) ? $rawBody : '',
            remoteAddr: $remoteAddr,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private static function resolveClientIp(array $headers, string $remoteAddr): string
    {
        $realIp = self::resolveHeader($headers, 'x-real-ip');
        if ($realIp !== null && filter_var($realIp, FILTER_VALIDATE_IP) !== false) {
            return $realIp;
        }

        $forwardedFor = self::resolveHeader($headers, 'x-forwarded-for');
        if ($forwardedFor !== null) {
            $first = trim(explode(',', $forwardedFor)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }

        return $remoteAddr;
    }

    /**
     * @param array<string, string> $headers
     */
    private static function resolveHeader(array $headers, string $needle): ?string
    {
        foreach ($headers as $name => $value) {
            if (strtolower($name) === $needle && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}

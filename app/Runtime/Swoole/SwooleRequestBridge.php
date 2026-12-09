<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Http\Request;
use App\Core\Http\RequestFactory;
use App\Core\Http\Response;
use OpenSwoole\Http\Request as SwooleRequest;
use OpenSwoole\Http\Response as SwooleResponse;

final readonly class SwooleRequestBridge
{
    public static function toRequest(SwooleRequest $swooleRequest): Request
    {
        /** @var array<string, mixed> $server */
        $server = $swooleRequest->server ?? [];
        /** @var array<string, string> $headers */
        $headers = [];
        /** @var array<string, mixed> $rawHeaders */
        $rawHeaders = $swooleRequest->header ?? [];
        foreach ($rawHeaders as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $headers[$k] = (string) $v;
            }
        }

        /** @var array<string, mixed> $query */
        $query = $swooleRequest->get ?? [];

        $method = isset($server['request_method']) && is_string($server['request_method'])
            ? $server['request_method']
            : 'GET';

        $uri = isset($server['request_uri']) && is_string($server['request_uri'])
            ? $server['request_uri']
            : '/';

        if (isset($server['query_string']) && is_string($server['query_string']) && $server['query_string'] !== '') {
            $uri .= '?' . $server['query_string'];
        }

        $remoteAddr = isset($server['remote_addr']) && is_string($server['remote_addr'])
            ? $server['remote_addr']
            : '127.0.0.1';

        $rawBody = $swooleRequest->rawContent();

        return RequestFactory::fromRaw(
            method: $method,
            uri: $uri,
            queryParams: $query,
            headers: $headers,
            rawBody: is_string($rawBody) ? $rawBody : '',
            remoteAddr: $remoteAddr,
        );
    }

    public static function emit(Response $response, SwooleResponse $swooleResponse): void
    {
        $swooleResponse->status($response->status->value, $response->status->reasonPhrase());

        foreach ($response->headers as $name => $value) {
            $swooleResponse->header($name, $value);
        }

        $swooleResponse->end($response->body);
    }
}

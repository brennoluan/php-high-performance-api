<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Exceptions\BadRequestException;
use App\Core\Serialization\JsonSerializer;

/**
 * Immutable request-scoped HTTP representation.
 * Never store an instance of Request on a singleton service.
 */
final readonly class Request
{
    /** @var array<string, string> */
    private array $normalizedHeaders;

    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, string> $headers
     * @param array<string, string> $routeParams
     * @param array<string, mixed> $attributes
     * @param ?array<string, mixed> $parsedBody
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $uri,
        public array $queryParams = [],
        array $headers = [],
        public string $rawBody = '',
        public string $clientIp = '127.0.0.1',
        public string $requestId = '',
        public array $routeParams = [],
        public array $attributes = [],
        private ?array $parsedBody = null,
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }
        $this->normalizedHeaders = $normalized;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->normalizedHeaders[strtolower($name)] ?? $default;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->normalizedHeaders;
    }

    public function query(string $name, mixed $default = null): mixed
    {
        return $this->queryParams[$name] ?? $default;
    }

    public function queryInt(string $name, int $default, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): int
    {
        $val = $this->queryParams[$name] ?? null;
        if ($val === null || $val === '') {
            return $default;
        }

        if (!is_numeric($val)) {
            throw new BadRequestException(sprintf('Query parameter "%s" must be an integer.', $name));
        }

        $intVal = (int) $val;

        return max($min, min($max, $intVal));
    }

    public function queryString(string $name, string $default = ''): string
    {
        $val = $this->queryParams[$name] ?? null;
        if (!is_scalar($val)) {
            return $default;
        }

        return trim((string) $val);
    }

    public function routeParam(string $name, ?string $default = null): ?string
    {
        return $this->routeParams[$name] ?? $default;
    }

    public function routeParamInt(string $name): int
    {
        $raw = $this->routeParams[$name] ?? null;
        if ($raw === null || !ctype_digit($raw)) {
            throw new BadRequestException(sprintf('Route parameter "%s" must be a positive integer.', $name));
        }

        return (int) $raw;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->parsedBody !== null) {
            return $this->parsedBody;
        }

        return (new JsonSerializer())->decodeObject($this->rawBody);
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization');
        if ($auth === null || !str_starts_with($auth, 'Bearer ')) {
            return null;
        }

        $token = trim(substr($auth, 7));

        return $token === '' ? null : $token;
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function withAttribute(string $name, mixed $value): self
    {
        $attributes = $this->attributes;
        $attributes[$name] = $value;

        return new self(
            method: $this->method,
            path: $this->path,
            uri: $this->uri,
            queryParams: $this->queryParams,
            headers: $this->normalizedHeaders,
            rawBody: $this->rawBody,
            clientIp: $this->clientIp,
            requestId: $this->requestId,
            routeParams: $this->routeParams,
            attributes: $attributes,
            parsedBody: $this->parsedBody,
        );
    }

    /**
     * @param array<string, string> $routeParams
     */
    public function withRouteParams(array $routeParams): self
    {
        return new self(
            method: $this->method,
            path: $this->path,
            uri: $this->uri,
            queryParams: $this->queryParams,
            headers: $this->normalizedHeaders,
            rawBody: $this->rawBody,
            clientIp: $this->clientIp,
            requestId: $this->requestId,
            routeParams: $routeParams,
            attributes: $this->attributes,
            parsedBody: $this->parsedBody,
        );
    }

    public function withRequestId(string $requestId): self
    {
        return new self(
            method: $this->method,
            path: $this->path,
            uri: $this->uri,
            queryParams: $this->queryParams,
            headers: $this->normalizedHeaders,
            rawBody: $this->rawBody,
            clientIp: $this->clientIp,
            requestId: $requestId,
            routeParams: $this->routeParams,
            attributes: $this->attributes,
            parsedBody: $this->parsedBody,
        );
    }
}

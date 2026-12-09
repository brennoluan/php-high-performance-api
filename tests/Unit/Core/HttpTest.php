<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Exceptions\BadRequestException;
use App\Core\Http\HttpStatus;
use App\Core\Http\JsonResponse;
use App\Core\Http\RequestFactory;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    public function testRequestFactoryNormalizesHeadersAndClientIp(): void
    {
        $request = RequestFactory::fromRaw(
            method: 'post',
            uri: '/api/v1/users/?page=2',
            queryParams: ['page' => '2'],
            headers: [
                'Content-Type' => 'application/json',
                'X-Forwarded-For' => '203.0.113.10, 10.0.0.1',
                'Authorization' => 'Bearer secret-token',
            ],
            rawBody: '{"name":"Alice"}',
            remoteAddr: '127.0.0.1',
        );

        self::assertSame('POST', $request->method);
        self::assertSame('/api/v1/users', $request->path);
        self::assertSame(2, $request->queryInt('page', 1));
        self::assertSame('203.0.113.10', $request->clientIp);
        self::assertSame('secret-token', $request->bearerToken());
        self::assertSame(['name' => 'Alice'], $request->json());
    }

    public function testInvalidJsonThrowsBadRequestException(): void
    {
        $request = RequestFactory::fromRaw('POST', '/api/v1/users', rawBody: '{invalid-json');

        $this->expectException(BadRequestException::class);
        $request->json();
    }

    public function testJsonResponseEncodesWithUtf8Header(): void
    {
        $response = new JsonResponse(['hello' => 'world'], HttpStatus::CREATED);

        self::assertSame(201, $response->status->value);
        self::assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        self::assertSame('{"hello":"world"}', $response->body);
    }
}

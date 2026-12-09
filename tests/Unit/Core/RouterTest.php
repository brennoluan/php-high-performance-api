<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Exceptions\MethodNotAllowedException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware\SecurityHeadersMiddleware;
use App\Core\Routing\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesAllHttpMethodsAndParams(): void
    {
        $router = new Router();
        $handler = static fn (Request $r): Response => new JsonResponse(['ok' => true]);

        $router->get('/users/{id:\d+}', $handler, name: 'users.show');
        $router->post('/users', $handler);
        $router->put('/users/{id:\d+}', $handler);
        $router->patch('/users/{id:\d+}', $handler);
        $router->delete('/users/{id:\d+}', $handler);

        $match = $router->match('GET', '/users/42');
        self::assertSame('/users/{id:\d+}', $match->route->pattern);
        self::assertSame(['id' => '42'], $match->params);
        self::assertSame('/users/42', $router->url('users.show', ['id' => 42]));

        self::assertSame('POST', $router->match('POST', '/users')->route->method);
        self::assertSame('PUT', $router->match('PUT', '/users/7')->route->method);
        self::assertSame('PATCH', $router->match('PATCH', '/users/7')->route->method);
        self::assertSame('DELETE', $router->match('DELETE', '/users/7')->route->method);
    }

    public function testRouteGroupsInheritPrefixAndMiddleware(): void
    {
        $router = new Router();
        $handler = static fn (Request $r): Response => new Response('ok');

        $router->group('/api/v1', static function (\App\Core\Contracts\RouterInterface $r) use ($handler): void {
            $r->get('/items/{id}', $handler);
        }, [SecurityHeadersMiddleware::class]);

        $match = $router->match('GET', '/api/v1/items/abc');
        self::assertSame('/api/v1/items/{id}', $match->route->pattern);
        self::assertSame([SecurityHeadersMiddleware::class], $match->route->middleware);
        self::assertSame(['id' => 'abc'], $match->params);
    }

    public function testThrowsNotFoundExceptionForUnknownRoute(): void
    {
        $router = new Router();
        $router->get('/health', static fn (Request $r): Response => new Response('ok'));

        $this->expectException(NotFoundException::class);
        $router->match('GET', '/missing');
    }

    public function testThrowsMethodNotAllowedWithAllowHeader(): void
    {
        $router = new Router();
        $router->get('/health', static fn (Request $r): Response => new Response('ok'));

        try {
            $router->match('POST', '/health');
            self::fail('Expected MethodNotAllowedException');
        } catch (MethodNotAllowedException $e) {
            self::assertSame(405, $e->status->value);
            self::assertSame('GET', $e->headers['Allow'] ?? null);
        }
    }
}

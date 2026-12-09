<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Routing\Route;
use App\Core\Routing\RouteMatch;

interface RouterInterface
{
    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function addRoute(
        string $method,
        string $path,
        callable|array $handler,
        array $middleware = [],
        ?string $name = null,
    ): Route;

    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function get(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route;

    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function post(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route;

    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function put(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route;

    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function patch(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route;

    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function delete(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route;

    /**
     * @param callable(RouterInterface): void $callback
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function group(string $prefix, callable $callback, array $middleware = []): void;

    public function match(string $method, string $path): RouteMatch;

    /**
     * @param array<string, string|int> $params
     */
    public function url(string $name, array $params = []): string;
}

<?php

declare(strict_types=1);

namespace App\Core\Routing;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RouterInterface;
use App\Core\Exceptions\MethodNotAllowedException;
use App\Core\Exceptions\NotFoundException;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;

use function FastRoute\simpleDispatcher;

use InvalidArgumentException;

final class Router implements RouterInterface
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, Route> */
    private array $namedRoutes = [];

    private string $groupPrefix = '';

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $groupMiddleware = [];

    private ?Dispatcher $dispatcher = null;

    public function addRoute(
        string $method,
        string $path,
        callable|array $handler,
        array $middleware = [],
        ?string $name = null,
    ): Route {
        $fullPath = $this->normalizePath($this->groupPrefix . '/' . ltrim($path, '/'));
        $mergedMiddleware = [...$this->groupMiddleware, ...$middleware];

        $route = new Route(
            method: strtoupper($method),
            pattern: $fullPath,
            handler: $handler,
            middleware: $mergedMiddleware,
            name: $name,
        );

        $this->routes[] = $route;
        if ($name !== null) {
            $this->namedRoutes[$name] = $route;
        }

        // Invalidate compiled dispatcher when new routes are registered during boot
        $this->dispatcher = null;

        return $route;
    }

    public function get(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route
    {
        return $this->addRoute('GET', $path, $handler, $middleware, $name);
    }

    public function post(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route
    {
        return $this->addRoute('POST', $path, $handler, $middleware, $name);
    }

    public function put(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route
    {
        return $this->addRoute('PUT', $path, $handler, $middleware, $name);
    }

    public function patch(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route
    {
        return $this->addRoute('PATCH', $path, $handler, $middleware, $name);
    }

    public function delete(string $path, callable|array $handler, array $middleware = [], ?string $name = null): Route
    {
        return $this->addRoute('DELETE', $path, $handler, $middleware, $name);
    }

    public function group(string $prefix, callable $callback, array $middleware = []): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;

        $this->groupPrefix = $this->normalizePath($previousPrefix . '/' . ltrim($prefix, '/'));
        if ($this->groupPrefix === '/') {
            $this->groupPrefix = '';
        }
        $this->groupMiddleware = [...$previousMiddleware, ...$middleware];

        try {
            $callback($this);
        } finally {
            $this->groupPrefix = $previousPrefix;
            $this->groupMiddleware = $previousMiddleware;
        }
    }

    public function compile(): void
    {
        $routes = $this->routes;
        $this->dispatcher = simpleDispatcher(static function (RouteCollector $collector) use ($routes): void {
            foreach ($routes as $index => $route) {
                $collector->addRoute($route->method, $route->pattern, $index);
            }
        });
    }

    public function match(string $method, string $path): RouteMatch
    {
        if ($this->dispatcher === null) {
            $this->compile();
        }

        $normalizedPath = $this->normalizePath($path);
        /** @var Dispatcher $dispatcher */
        $dispatcher = $this->dispatcher;
        $routeInfo = $dispatcher->dispatch(strtoupper($method), $normalizedPath);

        if ($routeInfo[0] === Dispatcher::NOT_FOUND) {
            throw new NotFoundException(sprintf('Route "%s %s" not found.', strtoupper($method), $normalizedPath));
        }

        if ($routeInfo[0] === Dispatcher::METHOD_NOT_ALLOWED) {
            $rawAllowed = $routeInfo[1];
            $allowed = [];
            if (is_array($rawAllowed)) {
                foreach ($rawAllowed as $m) {
                    if (is_string($m)) {
                        $allowed[] = $m;
                    }
                }
            }
            throw new MethodNotAllowedException($allowed);
        }

        /** @var int $routeIndex */
        $routeIndex = $routeInfo[1];
        /** @var array<string, string> $params */
        $params = $routeInfo[2];

        return new RouteMatch($this->routes[$routeIndex], $params);
    }

    public function url(string $name, array $params = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new InvalidArgumentException(sprintf('Named route "%s" does not exist.', $name));
        }

        $pattern = $this->namedRoutes[$name]->pattern;
        foreach ($params as $key => $value) {
            $pattern = (string) preg_replace(
                '/\{' . preg_quote($key, '/') . '(?::[^}]+)?\}/',
                rawurlencode((string) $value),
                $pattern,
            );
        }

        return $pattern;
    }

    /**
     * @return list<Route>
     */
    public function all(): array
    {
        return $this->routes;
    }

    private function normalizePath(string $path): string
    {
        $collapsed = (string) preg_replace('#/+#', '/', '/' . ltrim($path, '/'));
        if ($collapsed !== '/' && str_ends_with($collapsed, '/')) {
            return rtrim($collapsed, '/');
        }

        return $collapsed;
    }
}

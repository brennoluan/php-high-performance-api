<?php

declare(strict_types=1);

namespace App\Core\Application;

use App\Core\Contracts\ContainerInterface;
use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Contracts\RouterInterface;
use App\Core\Exceptions\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Pipeline\MiddlewarePipeline;
use RuntimeException;

/**
 * Pure HTTP kernel completely decoupled from OpenSwoole and PHP-FPM.
 * Safe for persistent multi-request workers: holds zero per-request mutable state.
 */
final class Application implements RequestHandlerInterface
{
    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $globalMiddleware = [];

    private readonly MiddlewarePipeline $pipeline;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly RouterInterface $router,
    ) {
        $this->pipeline = new MiddlewarePipeline($this->container);
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface $middleware
     */
    public function addMiddleware(string|MiddlewareInterface $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    public function router(): RouterInterface
    {
        return $this->router;
    }

    public function container(): ContainerInterface
    {
        return $this->container;
    }

    public function handle(Request $request): Response
    {
        $routeMatch = null;
        $routingException = null;

        try {
            $routeMatch = $this->router->match($request->method, $request->path);
            $request = $request
                ->withRouteParams($routeMatch->params)
                ->withAttribute('route_pattern', $routeMatch->route->pattern);
        } catch (HttpException $e) {
            $routingException = $e;
            $request = $request->withAttribute('route_pattern', '__unmatched__');
        }

        $middlewares = $routeMatch !== null
            ? [...$this->globalMiddleware, ...$routeMatch->route->middleware]
            : $this->globalMiddleware;

        $container = $this->container;

        $coreHandler = new readonly class ($routeMatch, $routingException, $container) implements RequestHandlerInterface {
            public function __construct(
                private ?\App\Core\Routing\RouteMatch $routeMatch,
                private ?HttpException $routingException,
                private ContainerInterface $container,
            ) {
            }

            public function handle(Request $request): Response
            {
                if ($this->routingException !== null) {
                    throw $this->routingException;
                }

                if ($this->routeMatch === null) {
                    throw new RuntimeException('No route matched.');
                }

                $handler = $this->routeMatch->route->handler;

                if (is_array($handler)) {
                    [$controllerClass, $method] = $handler;
                    if (!is_string($controllerClass) || !class_exists($controllerClass)) {
                        throw new RuntimeException('Invalid controller class in route handler.');
                    }
                    $controller = $this->container->make($controllerClass);
                    /** @var callable(Request): Response $callable */
                    $callable = [$controller, $method];

                    return $callable($request);
                }

                if (is_callable($handler)) {
                    $result = $handler($request);
                    if (!$result instanceof Response) {
                        throw new RuntimeException('Route handler must return an instance of Response.');
                    }

                    return $result;
                }

                throw new RuntimeException('Invalid route handler.');
            }
        };

        return $this->pipeline->handle($request, $middlewares, $coreHandler);
    }
}

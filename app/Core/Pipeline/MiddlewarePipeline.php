<?php

declare(strict_types=1);

namespace App\Core\Pipeline;

use App\Core\Contracts\ContainerInterface;
use App\Core\Contracts\MiddlewareInterface;
use App\Core\Contracts\RequestHandlerInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;

final readonly class MiddlewarePipeline
{
    public function __construct(
        private ContainerInterface $container,
    ) {
    }

    /**
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middlewares
     */
    public function handle(
        Request $request,
        array $middlewares,
        RequestHandlerInterface $coreHandler,
    ): Response {
        $next = $coreHandler;

        for ($i = count($middlewares) - 1; $i >= 0; --$i) {
            $item = $middlewares[$i];
            $middleware = is_string($item) ? $this->container->make($item) : $item;
            $currentNext = $next;

            $next = new readonly class ($middleware, $currentNext) implements RequestHandlerInterface {
                public function __construct(
                    private MiddlewareInterface $middleware,
                    private RequestHandlerInterface $next,
                ) {
                }

                public function handle(Request $request): Response
                {
                    return $this->middleware->process($request, $this->next);
                }
            };
        }

        return $next->handle($request);
    }
}

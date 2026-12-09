<?php

declare(strict_types=1);

namespace App\Core\Routing;

use App\Core\Contracts\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;

final readonly class Route
{
    /**
     * @param callable(Request): Response|array{0: class-string, 1: string} $handler
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     */
    public function __construct(
        public string $method,
        public string $pattern,
        public mixed $handler,
        public array $middleware = [],
        public ?string $name = null,
    ) {
    }
}

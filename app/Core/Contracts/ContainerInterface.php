<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Psr\Container\ContainerInterface as PsrContainerInterface;

interface ContainerInterface extends PsrContainerInterface
{
    /**
     * @param callable(ContainerInterface): mixed|class-string $concrete
     */
    public function bind(string $abstract, callable|string $concrete): void;

    /**
     * @param callable(ContainerInterface): mixed|class-string $concrete
     */
    public function singleton(string $abstract, callable|string $concrete): void;

    public function instance(string $abstract, object $instance): void;

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function make(string $id): object;
}

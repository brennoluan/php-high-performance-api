<?php

declare(strict_types=1);

namespace App\Core\Container;

use App\Core\Contracts\ContainerInterface;
use Psr\Container\ContainerInterface as PsrContainerInterface;

final class Container implements ContainerInterface
{
    /**
     * @var array<string, array{concrete: callable(ContainerInterface): mixed|class-string, shared: bool}>
     */
    private array $bindings = [];

    /**
     * @var array<string, object>
     */
    private array $instances = [];

    /**
     * @var array<string, true>
     */
    private array $resolving = [];

    /**
     * @var list<string>
     */
    private array $resolutionStack = [];

    public function __construct(
        private readonly ReflectionCache $reflectionCache = new ReflectionCache(),
    ) {
        $this->instances[self::class] = $this;
        $this->instances[ContainerInterface::class] = $this;
        $this->instances[PsrContainerInterface::class] = $this;
    }

    public function bind(string $abstract, callable|string $concrete): void
    {
        unset($this->instances[$abstract]);
        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared' => false,
        ];
    }

    public function singleton(string $abstract, callable|string $concrete): void
    {
        unset($this->instances[$abstract]);
        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared' => true,
        ];
    }

    public function instance(string $abstract, object $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id])
            || isset($this->bindings[$id])
            || class_exists($id);
    }

    public function get(string $id): mixed
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            throw new CircularDependencyException([...$this->resolutionStack, $id]);
        }

        $this->resolving[$id] = true;
        $this->resolutionStack[] = $id;

        try {
            if (isset($this->bindings[$id])) {
                $binding = $this->bindings[$id];
                $concrete = $binding['concrete'];

                $resolved = is_callable($concrete)
                    ? $concrete($this)
                    : $this->autowire($concrete);

                if ($binding['shared']) {
                    if (!is_object($resolved)) {
                        throw new ContainerException(sprintf(
                            'Singleton binding "%s" must resolve to an object, got %s.',
                            $id,
                            get_debug_type($resolved),
                        ));
                    }
                    $this->instances[$id] = $resolved;
                }

                return $resolved;
            }

            if (class_exists($id)) {
                return $this->autowire($id);
            }

            throw new NotFoundException(sprintf('Service "%s" is not bound in container.', $id));
        } finally {
            unset($this->resolving[$id]);
            array_pop($this->resolutionStack);
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function make(string $id): object
    {
        $resolved = $this->get($id);
        if (!$resolved instanceof $id) {
            throw new ContainerException(sprintf(
                'Service "%s" did not resolve to an instance of "%s".',
                $id,
                $id,
            ));
        }

        return $resolved;
    }

    public function getReflectionCache(): ReflectionCache
    {
        return $this->reflectionCache;
    }

    /**
     * @param class-string $className
     */
    private function autowire(string $className): object
    {
        $meta = $this->reflectionCache->getMetadata($className);

        if (!$meta['instantiable']) {
            throw new ContainerException(sprintf(
                'Class "%s" is not instantiable.',
                $className,
            ));
        }

        if ($meta['parameters'] === []) {
            return new $className();
        }

        $args = [];
        foreach ($meta['parameters'] as $param) {
            if ($param['class'] !== null) {
                $args[] = $this->get($param['class']);
                continue;
            }

            if ($param['hasDefault']) {
                $args[] = $param['defaultValue'];
                continue;
            }

            if ($param['allowsNull']) {
                $args[] = null;
                continue;
            }

            throw new ContainerException(sprintf(
                'Cannot resolve scalar/untyped parameter "$%s" of "%s::__construct()".',
                $param['name'],
                $className,
            ));
        }

        return new $className(...$args);
    }
}

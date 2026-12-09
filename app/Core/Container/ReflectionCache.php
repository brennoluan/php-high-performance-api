<?php

declare(strict_types=1);

namespace App\Core\Container;

use ReflectionClass;
use ReflectionNamedType;

/**
 * Caches constructor parameter metadata per class so repeated container resolutions
 * avoid expensive ReflectionClass/ReflectionParameter allocations on hot paths.
 */
final class ReflectionCache
{
    /**
     * @var array<class-string, array{
     *     instantiable: bool,
     *     parameters: list<array{
     *         name: string,
     *         class: ?class-string,
     *         allowsNull: bool,
     *         hasDefault: bool,
     *         defaultValue: mixed
     *     }>
     * }>
     */
    private array $cache = [];

    /**
     * @param class-string $className
     * @return array{
     *     instantiable: bool,
     *     parameters: list<array{
     *         name: string,
     *         class: ?class-string,
     *         allowsNull: bool,
     *         hasDefault: bool,
     *         defaultValue: mixed
     *     }>
     * }
     */
    public function getMetadata(string $className): array
    {
        if (isset($this->cache[$className])) {
            return $this->cache[$className];
        }

        $reflection = new ReflectionClass($className);
        $instantiable = $reflection->isInstantiable();
        $parameters = [];

        $constructor = $reflection->getConstructor();
        if ($constructor !== null) {
            foreach ($constructor->getParameters() as $param) {
                $type = $param->getType();
                $dependencyClass = null;

                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    $typeName = $type->getName();
                    if (class_exists($typeName) || interface_exists($typeName)) {
                        /** @var class-string $typeName */
                        $dependencyClass = $typeName;
                    }
                }

                $hasDefault = $param->isDefaultValueAvailable();

                $parameters[] = [
                    'name' => $param->getName(),
                    'class' => $dependencyClass,
                    'allowsNull' => $param->allowsNull(),
                    'hasDefault' => $hasDefault,
                    'defaultValue' => $hasDefault ? $param->getDefaultValue() : null,
                ];
            }
        }

        return $this->cache[$className] = [
            'instantiable' => $instantiable,
            'parameters' => $parameters,
        ];
    }

    public function cachedClassCount(): int
    {
        return count($this->cache);
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Container;

final class CircularDependencyException extends ContainerException
{
    /**
     * @param list<string> $chain
     */
    public function __construct(array $chain)
    {
        parent::__construct(sprintf(
            'Circular dependency detected: %s',
            implode(' -> ', $chain),
        ));
    }
}

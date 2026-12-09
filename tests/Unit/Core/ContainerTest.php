<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Container\CircularDependencyException;
use App\Core\Container\Container;
use App\Core\Container\ContainerException;
use App\Core\Container\NotFoundException;
use PHPUnit\Framework\TestCase;

final class ContainerTest extends TestCase
{
    public function testAutowiringAndReflectionCache(): void
    {
        $container = new Container();

        $first = $container->make(ContainerServiceA::class);
        $second = $container->make(ContainerServiceA::class);

        self::assertInstanceOf(ContainerServiceA::class, $first);
        self::assertNotSame($first, $second);
        self::assertGreaterThanOrEqual(2, $container->getReflectionCache()->cachedClassCount());
    }

    public function testSingletonReturnsSameInstance(): void
    {
        $container = new Container();
        $container->singleton(ContainerDepInterface::class, ContainerDepImpl::class);

        $a = $container->get(ContainerDepInterface::class);
        $b = $container->get(ContainerDepInterface::class);

        self::assertInstanceOf(ContainerDepImpl::class, $a);
        self::assertSame($a, $b);
    }

    public function testTransientBindingReturnsNewInstanceEachTime(): void
    {
        $container = new Container();
        $container->bind(ContainerDepInterface::class, ContainerDepImpl::class);

        $a = $container->get(ContainerDepInterface::class);
        $b = $container->get(ContainerDepInterface::class);

        self::assertNotSame($a, $b);
    }

    public function testCircularDependencyThrowsClearException(): void
    {
        $container = new Container();

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('Circular dependency detected');

        $container->get(CircularA::class);
    }

    public function testUnboundServiceThrowsNotFoundException(): void
    {
        $container = new Container();

        $this->expectException(NotFoundException::class);
        $container->get('NonExistentService');
    }

    public function testUnresolvableScalarParameterThrowsContainerException(): void
    {
        $container = new Container();

        $this->expectException(ContainerException::class);
        $container->get(UnresolvableScalarService::class);
    }
}

interface ContainerDepInterface
{
}

final class ContainerDepImpl implements ContainerDepInterface
{
}

final class ContainerServiceB
{
}

final class ContainerServiceA
{
    public function __construct(
        public readonly ContainerServiceB $dep,
        public readonly string $defaultVal = 'ok',
    ) {
    }
}

final class CircularA
{
    public function __construct(public readonly CircularB $b)
    {
    }
}

final class CircularB
{
    public function __construct(public readonly CircularA $a)
    {
    }
}

final class UnresolvableScalarService
{
    public function __construct(public readonly string $required)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * @template TConnection of object
 */
interface ConnectionPoolInterface
{
    /**
     * @return TConnection
     */
    public function borrow(): object;

    /**
     * @param TConnection $connection
     */
    public function release(object $connection, bool $broken = false): void;

    /**
     * @template TResult
     * @param callable(TConnection): TResult $callback
     * @return TResult
     */
    public function withConnection(callable $callback): mixed;

    public function activeCount(): int;

    public function idleCount(): int;

    public function maxSize(): int;

    public function close(): void;
}

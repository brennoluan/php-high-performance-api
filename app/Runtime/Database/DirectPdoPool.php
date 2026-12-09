<?php

declare(strict_types=1);

namespace App\Runtime\Database;

use PDO;
use Throwable;

/**
 * Non-coroutine PDO connection manager for PHP-FPM and CLI scripts.
 */
final class DirectPdoPool implements PdoPoolInterface
{
    private ?PDO $connection = null;

    private int $active = 0;

    public function __construct(
        private readonly string $dsn,
        private readonly string $username,
        private readonly string $password,
    ) {
    }

    public function borrow(): object
    {
        if ($this->connection === null) {
            $this->connection = new PDO($this->dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::ATTR_TIMEOUT => 3,
            ]);
        }

        ++$this->active;

        return $this->connection;
    }

    public function release(object $connection, bool $broken = false): void
    {
        $this->active = max(0, $this->active - 1);

        if (!$broken) {
            try {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
            } catch (Throwable) {
                $broken = true;
            }
        }

        if ($broken) {
            $this->connection = null;
        }
    }

    public function withConnection(callable $callback): mixed
    {
        $conn = $this->borrow();
        $broken = false;

        try {
            return $callback($conn);
        } catch (Throwable $e) {
            $broken = true;
            throw $e;
        } finally {
            $this->release($conn, $broken);
        }
    }

    public function activeCount(): int
    {
        return $this->active;
    }

    public function idleCount(): int
    {
        return $this->connection !== null && $this->active === 0 ? 1 : 0;
    }

    public function maxSize(): int
    {
        return 1;
    }

    public function close(): void
    {
        $this->connection = null;
        $this->active = 0;
    }
}

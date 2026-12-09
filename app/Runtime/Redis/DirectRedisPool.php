<?php

declare(strict_types=1);

namespace App\Runtime\Redis;

use Redis;
use RuntimeException;
use Throwable;

/**
 * Non-coroutine Redis connection manager for PHP-FPM and CLI scripts.
 */
final class DirectRedisPool implements RedisPoolInterface
{
    private ?Redis $connection = null;

    private int $active = 0;

    public function __construct(
        private readonly string $host,
        private readonly int $port = 6379,
        private readonly string $password = '',
        private readonly int $database = 0,
        private readonly float $timeoutSeconds = 2.0,
    ) {
    }

    public function borrow(): object
    {
        if ($this->connection === null) {
            $redis = new Redis();
            if (!$redis->connect($this->host, $this->port, $this->timeoutSeconds)) {
                throw new RuntimeException(sprintf('Failed to connect to Redis at %s:%d', $this->host, $this->port));
            }
            if ($this->password !== '' && !$redis->auth($this->password)) {
                throw new RuntimeException('Redis authentication failed.');
            }
            if ($this->database !== 0 && !$redis->select($this->database)) {
                throw new RuntimeException(sprintf('Failed to select Redis database %d.', $this->database));
            }
            $this->connection = $redis;
        }

        ++$this->active;

        return $this->connection;
    }

    public function release(object $connection, bool $broken = false): void
    {
        $this->active = max(0, $this->active - 1);
        if ($broken) {
            try {
                $connection->close();
            } catch (Throwable) {
            }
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
        if ($this->connection !== null) {
            try {
                $this->connection->close();
            } catch (Throwable) {
            }
            $this->connection = null;
        }
        $this->active = 0;
    }
}

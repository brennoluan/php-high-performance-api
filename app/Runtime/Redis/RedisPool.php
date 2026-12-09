<?php

declare(strict_types=1);

namespace App\Runtime\Redis;

use App\Core\Exceptions\PoolExhaustedException;
use OpenSwoole\Coroutine\Channel;
use Redis;
use RedisException;
use RuntimeException;
use SplObjectStorage;
use Throwable;

/**
 * Coroutine-safe Redis connection pool backed by OpenSwoole\Coroutine\Channel.
 */
final class RedisPool implements RedisPoolInterface
{
    private readonly Channel $channel;

    /** @var SplObjectStorage<Redis, array{created_at: float, last_used_at: float}> */
    private SplObjectStorage $meta;

    private int $createdCount = 0;

    private int $activeCount = 0;

    private bool $closed = false;

    public function __construct(
        private readonly string $host,
        private readonly int $port = 6379,
        private readonly string $password = '',
        private readonly int $database = 0,
        private readonly int $maxSize = 16,
        private readonly float $acquireTimeoutSeconds = 2.0,
        private readonly int $maxIdleSeconds = 60,
    ) {
        $this->channel = new Channel(max(1, $this->maxSize));
        $this->meta = new SplObjectStorage();
    }

    public function borrow(): object
    {
        if ($this->closed) {
            throw new PoolExhaustedException('redis', 0.0);
        }

        if (!$this->channel->isEmpty()) {
            $conn = $this->channel->pop(0.001);
            if ($conn instanceof Redis) {
                return $this->prepareBorrowed($conn);
            }
        }

        if ($this->createdCount < $this->maxSize) {
            ++$this->createdCount;
            try {
                $conn = $this->createConnection();
                ++$this->activeCount;

                return $conn;
            } catch (Throwable $e) {
                --$this->createdCount;
                throw $e;
            }
        }

        $conn = $this->channel->pop($this->acquireTimeoutSeconds);
        if (!$conn instanceof Redis) {
            throw new PoolExhaustedException('redis', $this->acquireTimeoutSeconds);
        }

        return $this->prepareBorrowed($conn);
    }

    public function release(object $connection, bool $broken = false): void
    {
        $this->activeCount = max(0, $this->activeCount - 1);

        $now = microtime(true);
        if (isset($this->meta[$connection])) {
            $info = $this->meta[$connection];
            $this->meta[$connection] = [
                'created_at' => $info['created_at'],
                'last_used_at' => $now,
            ];
        }

        if ($this->closed || $broken) {
            $this->discardConnection($connection);

            return;
        }

        if (!$this->channel->push($connection, 0.5)) {
            $this->discardConnection($connection);
        }
    }

    public function withConnection(callable $callback): mixed
    {
        $conn = $this->borrow();
        $broken = false;

        try {
            return $callback($conn);
        } catch (RedisException $e) {
            $broken = true;
            throw $e;
        } finally {
            $this->release($conn, $broken);
        }
    }

    public function activeCount(): int
    {
        return $this->activeCount;
    }

    public function idleCount(): int
    {
        return $this->channel->length();
    }

    public function maxSize(): int
    {
        return $this->maxSize;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        while (!$this->channel->isEmpty()) {
            $conn = $this->channel->pop(0.01);
            if ($conn instanceof Redis) {
                $this->discardConnection($conn);
            }
        }
        $this->channel->close();
    }

    private function prepareBorrowed(Redis $connection): Redis
    {
        $now = microtime(true);
        $info = $this->meta[$connection] ?? ['created_at' => $now, 'last_used_at' => $now];

        if (($now - $info['last_used_at']) >= $this->maxIdleSeconds && !$this->ping($connection)) {
            $this->discardConnection($connection);
            ++$this->createdCount;
            try {
                $connection = $this->createConnection();
            } catch (Throwable $e) {
                --$this->createdCount;
                throw $e;
            }
        }

        ++$this->activeCount;

        return $connection;
    }

    private function createConnection(): Redis
    {
        $redis = new Redis();
        $connected = $redis->connect($this->host, $this->port, $this->acquireTimeoutSeconds);
        if (!$connected) {
            throw new RuntimeException(sprintf('Failed to connect to Redis at %s:%d', $this->host, $this->port));
        }

        if ($this->password !== '' && !$redis->auth($this->password)) {
            throw new RuntimeException('Redis authentication failed.');
        }

        if ($this->database !== 0 && !$redis->select($this->database)) {
            throw new RuntimeException(sprintf('Failed to select Redis database %d.', $this->database));
        }

        $now = microtime(true);
        $this->meta[$redis] = [
            'created_at' => $now,
            'last_used_at' => $now,
        ];

        return $redis;
    }

    private function ping(Redis $connection): bool
    {
        try {
            $res = $connection->ping();

            return $res === true || $res === '+PONG' || $res === 'PONG';
        } catch (Throwable) {
            return false;
        }
    }

    private function discardConnection(Redis $connection): void
    {
        try {
            $connection->close();
        } catch (Throwable) {
            // Ignore close errors on broken sockets
        }

        if (isset($this->meta[$connection])) {
            unset($this->meta[$connection]);
        }
        $this->createdCount = max(0, $this->createdCount - 1);
    }
}

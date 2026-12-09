<?php

declare(strict_types=1);

namespace App\Runtime\Database;

use App\Core\Contracts\MetricsRegistryInterface;
use App\Core\Exceptions\PoolExhaustedException;
use OpenSwoole\Coroutine\Channel;
use PDO;
use PDOException;
use SplObjectStorage;
use Throwable;

/**
 * Coroutine-safe PDO connection pool backed by OpenSwoole\Coroutine\Channel.
 *
 * Ownership guarantees:
 * - Each borrowed PDO instance belongs exclusively to a single coroutine until release().
 * - Never shared across concurrent coroutines or forked across worker processes.
 * - Uncommitted transactions are rolled back automatically before returning to the pool.
 * - Idle connections older than maxIdleSeconds are health-checked via SELECT 1.
 * - Connections exceeding maxLifetimeSeconds are transparently recycled.
 */
final class ConnectionPool implements PdoPoolInterface
{
    private readonly Channel $channel;

    /** @var SplObjectStorage<PDO, array{created_at: float, last_used_at: float}> */
    private SplObjectStorage $meta;

    private int $createdCount = 0;

    private int $activeCount = 0;

    private bool $closed = false;

    public function __construct(
        private readonly string $dsn,
        private readonly string $username,
        private readonly string $password,
        private readonly int $maxSize = 16,
        private readonly float $acquireTimeoutSeconds = 3.0,
        private readonly int $maxIdleSeconds = 60,
        private readonly int $maxLifetimeSeconds = 1800,
        private readonly ?MetricsRegistryInterface $metrics = null,
    ) {
        $this->channel = new Channel(max(1, $this->maxSize));
        $this->meta = new SplObjectStorage();
    }

    public function borrow(): object
    {
        if ($this->closed) {
            throw new PoolExhaustedException('mysql', 0.0);
        }

        $waitStart = hrtime(true);

        // Fast path: reuse an idle pooled connection if available immediately
        if (!$this->channel->isEmpty()) {
            $conn = $this->channel->pop(0.001);
            if ($conn instanceof PDO) {
                $this->recordWait($waitStart);

                return $this->prepareBorrowed($conn);
            }
        }

        // Scale up lazily up to maxSize without waiting
        if ($this->createdCount < $this->maxSize) {
            ++$this->createdCount;
            try {
                $conn = $this->createConnection();
                ++$this->activeCount;
                $this->recordWait($waitStart);

                return $conn;
            } catch (Throwable $e) {
                --$this->createdCount;
                throw $e;
            }
        }

        // Pool at capacity: suspend only the current coroutine up to acquireTimeoutSeconds
        $conn = $this->channel->pop($this->acquireTimeoutSeconds);
        $this->recordWait($waitStart);

        if (!$conn instanceof PDO) {
            throw new PoolExhaustedException('mysql', $this->acquireTimeoutSeconds);
        }

        return $this->prepareBorrowed($conn);
    }

    public function release(object $connection, bool $broken = false): void
    {
        $this->activeCount = max(0, $this->activeCount - 1);

        if (!$broken) {
            try {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
            } catch (Throwable) {
                $broken = true;
            }
        }

        $now = microtime(true);
        $expired = false;
        if (isset($this->meta[$connection])) {
            $info = $this->meta[$connection];
            $expired = ($now - $info['created_at']) >= $this->maxLifetimeSeconds;
            $this->meta[$connection] = [
                'created_at' => $info['created_at'],
                'last_used_at' => $now,
            ];
        }

        if ($this->closed || $broken || $expired) {
            $this->discardConnection($connection);

            return;
        }

        if (!$this->channel->push($connection, 0.5)) {
            $this->discardConnection($connection);
        }
    }

    public function withConnection(callable $callback): mixed
    {
        $connection = $this->borrow();
        $broken = false;

        try {
            return $callback($connection);
        } catch (PDOException $e) {
            $broken = $this->isConnectionError($e);
            throw $e;
        } finally {
            $this->release($connection, $broken);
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
            if ($conn instanceof PDO) {
                $this->discardConnection($conn);
            }
        }
        $this->channel->close();
    }

    private function prepareBorrowed(PDO $connection): PDO
    {
        $now = microtime(true);
        $info = $this->meta[$connection] ?? ['created_at' => $now, 'last_used_at' => $now];

        $tooOld = ($now - $info['created_at']) >= $this->maxLifetimeSeconds;
        $needsPing = ($now - $info['last_used_at']) >= $this->maxIdleSeconds;

        if ($tooOld || ($needsPing && !$this->ping($connection))) {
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

    private function createConnection(): PDO
    {
        $pdo = new PDO($this->dsn, $this->username, $this->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);

        $now = microtime(true);
        $this->meta[$pdo] = [
            'created_at' => $now,
            'last_used_at' => $now,
        ];

        return $pdo;
    }

    private function ping(PDO $connection): bool
    {
        try {
            $connection->query('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function discardConnection(PDO $connection): void
    {
        if (isset($this->meta[$connection])) {
            unset($this->meta[$connection]);
        }
        $this->createdCount = max(0, $this->createdCount - 1);
    }

    private function isConnectionError(PDOException $e): bool
    {
        $errorCode = $e->errorInfo[1] ?? null;
        if (in_array($errorCode, [2006, 2013, 2055], true)) {
            return true;
        }

        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'gone away') || str_contains($msg, 'lost connection');
    }

    private function recordWait(int $waitStartNs): void
    {
        if ($this->metrics === null) {
            return;
        }

        $waitSeconds = (hrtime(true) - $waitStartNs) / 1_000_000_000;
        $this->metrics->observeHistogram('database_pool_wait_seconds', $waitSeconds);
    }
}

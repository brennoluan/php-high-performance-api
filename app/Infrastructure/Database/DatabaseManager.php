<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use App\Core\Contracts\MetricsRegistryInterface;
use App\Runtime\Database\PdoPoolInterface;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class DatabaseManager
{
    public function __construct(
        private PdoPoolInterface $pool,
        private MetricsRegistryInterface $metrics,
        private LoggerInterface $logger,
        private float $slowQueryMs = 100.0,
    ) {
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        return $this->pool->withConnection(function (PDO $pdo) use ($sql, $params): array {
            $start = hrtime(true);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            /** @var list<array<string, mixed>> $rows */
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->observe('select', $sql, $start);

            return $rows;
        });
    }

    /**
     * @param array<int|string, mixed> $params
     * @return ?array<string, mixed>
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        return $this->pool->withConnection(function (PDO $pdo) use ($sql, $params): ?array {
            $start = hrtime(true);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->observe('select', $sql, $start);

            if (!is_array($row)) {
                return null;
            }

            /** @var array<string, mixed> $row */
            return $row;
        });
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function insert(string $sql, array $params = []): int
    {
        return $this->pool->withConnection(function (PDO $pdo) use ($sql, $params): int {
            $start = hrtime(true);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $id = (int) $pdo->lastInsertId();
            $this->observe('insert', $sql, $start);

            return $id;
        });
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function execute(string $sql, array $params = [], string $operation = 'write'): int
    {
        return $this->pool->withConnection(function (PDO $pdo) use ($sql, $params, $operation): int {
            $start = hrtime(true);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $affected = $stmt->rowCount();
            $this->observe($operation, $sql, $start);

            return $affected;
        });
    }

    /**
     * Execute a transactional unit of work on a single exclusively borrowed PDO connection.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        return $this->pool->withConnection(function (PDO $pdo) use ($callback): mixed {
            $start = hrtime(true);
            $pdo->beginTransaction();

            try {
                $result = $callback($pdo);
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
                $this->observe('transaction', 'TRANSACTION', $start);

                return $result;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        });
    }

    public function ping(): bool
    {
        try {
            $row = $this->selectOne('SELECT 1 AS ok');

            return $row !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private function observe(string $operation, string $sql, int $startNs): void
    {
        $durationSeconds = (hrtime(true) - $startNs) / 1_000_000_000;
        $this->metrics->observeHistogram('database_query_duration_seconds', $durationSeconds, [
            'operation' => $operation,
        ]);

        $durationMs = $durationSeconds * 1000.0;
        if ($durationMs >= $this->slowQueryMs) {
            $this->logger->warning('slow_database_query', [
                'operation' => $operation,
                'duration_ms' => round($durationMs, 3),
                'sql_preview' => substr((string) preg_replace('/\s+/', ' ', trim($sql)), 0, 160),
            ]);
        }
    }
}

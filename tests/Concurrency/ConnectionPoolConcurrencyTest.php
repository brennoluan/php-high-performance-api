<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Core\Exceptions\PoolExhaustedException;
use App\Core\Support\Config;
use App\Runtime\Database\ConnectionPool;
use App\Runtime\Redis\RedisPool;
use OpenSwoole\Coroutine;
use OpenSwoole\Coroutine\Channel;
use OpenSwoole\Runtime;
use PDO;
use PHPUnit\Framework\TestCase;
use Redis;
use Throwable;

final class ConnectionPoolConcurrencyTest extends TestCase
{
    private Config $config;

    protected function setUp(): void
    {
        if (!extension_loaded('openswoole')) {
            self::markTestSkipped('ext-openswoole is required for coroutine concurrency tests.');
        }

        /** @var Config $config */
        $config = require dirname(__DIR__, 2) . '/bootstrap/config.php';
        $this->config = $config;
    }

    public function testConcurrentMysqlReadsAndTransactionIsolationAcrossPooledConnections(): void
    {
        $failures = [];
        $completedReads = 0;
        $committedCount = 0;
        $rolledBackCount = 0;

        Coroutine::run(function () use (&$failures, &$completedReads, &$committedCount, &$rolledBackCount): void {
            Runtime::enableCoroutine(true, Runtime::HOOK_ALL);

            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $this->config->string('database.host', 'mysql'),
                $this->config->int('database.port', 3306),
                $this->config->string('database.database', 'high_perf_api'),
            );

            $pool = new ConnectionPool(
                dsn: $dsn,
                username: $this->config->string('database.username', 'api_user'),
                password: $this->config->string('database.password', ''),
                maxSize: 8,
                acquireTimeoutSeconds: 5.0,
            );

            $totalCoroutines = 32;
            $done = new Channel($totalCoroutines);

            for ($i = 0; $i < $totalCoroutines; ++$i) {
                Coroutine::create(static function () use ($i, $pool, $done, &$failures, &$completedReads, &$committedCount, &$rolledBackCount): void {
                    try {
                        if ($i % 4 === 0) {
                            // Verify uncommitted transaction rollback does not bleed into another coroutine
                            $sku = 'CONC-RB-' . $i . '-' . bin2hex(random_bytes(4));
                            $pool->withConnection(static function (PDO $pdo) use ($sku): void {
                                $pdo->beginTransaction();
                                $stmt = $pdo->prepare('INSERT INTO products (sku, name, description, price_cents, stock, category, active) VALUES (:sku, :name, :d, 500, 1, :c, 1)');
                                $stmt->execute(['sku' => $sku, 'name' => 'Temp', 'd' => 'x', 'c' => 'conc']);
                                Coroutine::usleep(10_000);
                                $pdo->rollBack();
                            });

                            $check = $pool->withConnection(static function (PDO $pdo) use ($sku): mixed {
                                $stmt = $pdo->prepare('SELECT id FROM products WHERE sku = :sku');
                                $stmt->execute(['sku' => $sku]);

                                return $stmt->fetch(PDO::FETCH_ASSOC);
                            });

                            if ($check !== false) {
                                $failures[] = 'Rolled back row leaked for ' . $sku;
                            } else {
                                ++$rolledBackCount;
                            }
                        } else {
                            $val = $pool->withConnection(static function (PDO $pdo) use ($i): int {
                                $stmt = $pdo->prepare('SELECT :n AS num');
                                $stmt->execute(['n' => $i]);
                                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                                return is_array($row) && is_numeric($row['num'] ?? null) ? (int) $row['num'] : -1;
                            });

                            if ($val !== $i) {
                                $failures[] = sprintf('Expected %d, got %d', $i, $val);
                            } else {
                                ++$completedReads;
                                ++$committedCount;
                            }
                        }
                    } catch (Throwable $e) {
                        $failures[] = $e->getMessage();
                    } finally {
                        $done->push(true);
                    }
                });
            }

            for ($i = 0; $i < $totalCoroutines; ++$i) {
                $done->pop(10.0);
            }

            self::assertSame(0, $pool->activeCount(), 'All borrowed MySQL connections must be released.');
            self::assertLessThanOrEqual(8, $pool->idleCount());
            $pool->close();
        });

        self::assertSame([], $failures, implode("\n", $failures));
        self::assertSame(24, $completedReads);
        self::assertSame(8, $rolledBackCount);
        self::assertSame(24, $committedCount);
    }

    public function testPoolExhaustionThrowsBoundedTimeoutAndRecoversCleanly(): void
    {
        $exhaustedCount = 0;
        $recoveredOk = false;
        $activeAfter = -1;

        Coroutine::run(function () use (&$exhaustedCount, &$recoveredOk, &$activeAfter): void {
            Runtime::enableCoroutine(true, Runtime::HOOK_ALL);

            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $this->config->string('database.host', 'mysql'),
                $this->config->int('database.port', 3306),
                $this->config->string('database.database', 'high_perf_api'),
            );

            $pool = new ConnectionPool(
                dsn: $dsn,
                username: $this->config->string('database.username', 'api_user'),
                password: $this->config->string('database.password', ''),
                maxSize: 2,
                acquireTimeoutSeconds: 0.12,
            );

            $done = new Channel(3);

            // 2 holders saturate pool for 0.35s
            for ($i = 0; $i < 2; ++$i) {
                Coroutine::create(static function () use ($pool, $done): void {
                    $pool->withConnection(static function (PDO $pdo): void {
                        $pdo->query('SELECT SLEEP(0.35)');
                    });
                    $done->push('holder');
                });
            }

            // 3rd coroutine arrives slightly later and must hit PoolExhaustedException after ~0.12s
            Coroutine::create(static function () use ($pool, $done, &$exhaustedCount): void {
                Coroutine::usleep(30_000);
                try {
                    $pool->withConnection(static fn (PDO $pdo): mixed => $pdo->query('SELECT 1'));
                } catch (PoolExhaustedException) {
                    ++$exhaustedCount;
                } finally {
                    $done->push('waiter');
                }
            });

            for ($i = 0; $i < 3; ++$i) {
                $done->pop(5.0);
            }

            // Pool must recover cleanly once holders finish
            $val = $pool->withConnection(static function (PDO $pdo): int {
                $stmt = $pdo->query('SELECT 1');

                return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
            });
            $recoveredOk = $val === 1;
            $activeAfter = $pool->activeCount();
            $pool->close();
        });

        self::assertSame(1, $exhaustedCount);
        self::assertTrue($recoveredOk);
        self::assertSame(0, $activeAfter);
    }

    public function testConcurrentRedisPoolOperations(): void
    {
        $finalValue = 0;
        $activeAfter = -1;

        Coroutine::run(function () use (&$finalValue, &$activeAfter): void {
            Runtime::enableCoroutine(true, Runtime::HOOK_ALL);

            $pool = new RedisPool(
                host: $this->config->string('redis.host', 'redis'),
                port: $this->config->int('redis.port', 6379),
                password: $this->config->string('redis.password', ''),
                database: $this->config->int('redis.database', 0),
                maxSize: 8,
                acquireTimeoutSeconds: 3.0,
            );

            $key = 'conc:counter:' . bin2hex(random_bytes(6));
            $workers = 40;
            $done = new Channel($workers);

            for ($i = 0; $i < $workers; ++$i) {
                Coroutine::create(static function () use ($pool, $key, $done): void {
                    $pool->withConnection(static function (Redis $redis) use ($key): void {
                        $redis->incr($key);
                    });
                    $done->push(true);
                });
            }

            for ($i = 0; $i < $workers; ++$i) {
                $done->pop(5.0);
            }

            $rawVal = $pool->withConnection(static fn (Redis $redis): mixed => $redis->get($key));
            $finalValue = is_numeric($rawVal) ? (int) $rawVal : 0;
            $pool->withConnection(static fn (Redis $redis): mixed => $redis->del($key));
            $activeAfter = $pool->activeCount();
            $pool->close();
        });

        self::assertSame(40, $finalValue);
        self::assertSame(0, $activeAfter);
    }
}

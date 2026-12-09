<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container\Container;
use App\Domain\Enums\OrderStatus;
use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\Interfaces\OrderRepositoryInterface;
use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Domain\ValueObjects\Email;
use App\Domain\ValueObjects\Money;
use App\Domain\ValueObjects\Pagination;
use App\Infrastructure\Cache\RedisCache;
use App\Infrastructure\Cache\RedisRateLimiter;
use App\Infrastructure\Database\DatabaseManager;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseAndRedisIntegrationTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $_ENV['APP_RUNTIME'] = 'cli';
        putenv('APP_RUNTIME=cli');

        /** @var callable(): Container $buildContainer */
        $buildContainer = require dirname(__DIR__, 2) . '/bootstrap/container.php';
        $this->container = $buildContainer();

        $db = $this->container->make(DatabaseManager::class);
        if (!$db->ping()) {
            self::markTestSkipped('MySQL is not reachable for integration tests.');
        }
    }

    public function testUserRepositoryCrudAndCacheInvalidation(): void
    {
        $repo = $this->container->make(UserRepositoryInterface::class);
        $email = new Email(sprintf('integration_%s@example.com', bin2hex(random_bytes(6))));

        $created = $repo->create('Integration User', $email, password_hash('Secret123!', PASSWORD_BCRYPT));
        self::assertGreaterThan(0, $created->id);

        try {
            // Read populates cache; second read hits cache
            $fetched1 = $repo->findById($created->id);
            $fetched2 = $repo->findById($created->id);
            self::assertNotNull($fetched1);
            self::assertNotNull($fetched2);
            self::assertSame('Integration User', $fetched2->name);

            // Update must invalidate stale cache entry
            $updated = $repo->update($created->id, name: 'Updated Integration User', status: UserStatus::INACTIVE);
            self::assertNotNull($updated);
            self::assertSame('Updated Integration User', $updated->name);

            $afterUpdate = $repo->findById($created->id);
            self::assertNotNull($afterUpdate);
            self::assertSame('Updated Integration User', $afterUpdate->name);
            self::assertSame(UserStatus::INACTIVE, $afterUpdate->status);

            // Pagination & allowlisted sorting
            $page = $repo->paginate(new Pagination(1, 5), role: UserRole::USER, sortBy: 'id', sortDir: 'DESC');
            self::assertNotEmpty($page['items']);
            self::assertGreaterThan(0, $page['total']);
        } finally {
            self::assertTrue($repo->delete($created->id));
            self::assertNull($repo->findById($created->id));
        }
    }

    public function testProductAndOrderRepositoriesAndTransactionRollback(): void
    {
        $db = $this->container->make(DatabaseManager::class);
        $products = $this->container->make(ProductRepositoryInterface::class);
        $orders = $this->container->make(OrderRepositoryInterface::class);

        $sku = 'INT-' . strtoupper(bin2hex(random_bytes(5)));
        $product = $products->create($sku, 'Integration Product', 'Desc', new Money(4999), 10, 'testing');
        self::assertSame($sku, $product->sku);

        try {
            $loaded = $products->findById($product->id);
            self::assertNotNull($loaded);
            self::assertSame(4999, $loaded->price->cents);

            // Transaction rollback must leave zero persisted rows
            $rollbackSku = 'RB-' . strtoupper(bin2hex(random_bytes(5)));
            try {
                $db->transaction(static function (PDO $pdo) use ($rollbackSku): void {
                    $stmt = $pdo->prepare(
                        'INSERT INTO products (sku, name, description, price_cents, stock, category, active) VALUES (:sku, :name, :desc, 1000, 1, :cat, 1)',
                    );
                    $stmt->execute(['sku' => $rollbackSku, 'name' => 'Rolled Back', 'desc' => 'x', 'cat' => 'test']);
                    throw new RuntimeException('Force rollback');
                });
            } catch (RuntimeException) {
                // Expected to trigger rollback
            }
            $row = $db->selectOne('SELECT id FROM products WHERE sku = :sku', ['sku' => $rollbackSku]);
            self::assertNull($row);

            // Order summary metrics
            $summary = $orders->summaryMetrics();
            self::assertGreaterThanOrEqual(0, $summary['total_orders']);
            $order = $orders->create(1, new Money(2500), OrderStatus::PAID);
            self::assertGreaterThan(0, $order->id);
            $db->execute('DELETE FROM orders WHERE id = :id', ['id' => $order->id], 'delete');
        } finally {
            $db->execute('DELETE FROM products WHERE id = :id', ['id' => $product->id], 'delete');
        }
    }

    public function testRedisCacheStampedeRememberAndAtomicRateLimiter(): void
    {
        $cache = $this->container->make(RedisCache::class)->forNamespace('integration_test');
        self::assertTrue($cache->ping());

        $key = 'test_key_' . bin2hex(random_bytes(6));
        $calls = 0;
        $first = $cache->remember($key, 30, static function () use (&$calls): string {
            ++$calls;

            return 'computed-value';
        });
        $second = $cache->remember($key, 30, static function () use (&$calls): string {
            ++$calls;

            return 'should-not-run';
        });

        self::assertSame('computed-value', $first);
        self::assertSame('computed-value', $second);
        self::assertSame(1, $calls);
        self::assertTrue($cache->delete($key));

        $limiter = $this->container->make(RedisRateLimiter::class);
        $subject = 'test_rl_' . bin2hex(random_bytes(6));

        $r1 = $limiter->attempt($subject, 2, 30);
        $r2 = $limiter->attempt($subject, 2, 30);
        $r3 = $limiter->attempt($subject, 2, 30);

        self::assertTrue($r1['allowed']);
        self::assertSame(1, $r1['remaining']);
        self::assertTrue($r2['allowed']);
        self::assertSame(0, $r2['remaining']);
        self::assertFalse($r3['allowed']);
    }
}

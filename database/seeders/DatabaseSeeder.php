<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Infrastructure\Database\DatabaseManager;
use App\Infrastructure\Security\PasswordHasher;
use PDO;

/**
 * Deterministic, idempotent database seeder creating realistic datasets for testing & benchmarks.
 */
final readonly class DatabaseSeeder
{
    public function __construct(
        private DatabaseManager $db,
        private PasswordHasher $hasher,
    ) {
    }

    /**
     * @return array{users: int, products: int, orders: int}
     */
    public function run(int $userCount = 500, int $productCount = 300, int $orderCount = 1000): array
    {
        $existingUsers = $this->db->selectOne('SELECT COUNT(*) AS cnt FROM users');
        if (isset($existingUsers['cnt']) && is_numeric($existingUsers['cnt']) && (int) $existingUsers['cnt'] >= $userCount) {
            return ['users' => 0, 'products' => 0, 'orders' => 0];
        }

        // Pre-compute single bcrypt hash so seeding 500 users finishes in milliseconds
        $defaultHash = $this->hasher->hash('Password123!');

        return $this->db->transaction(function (PDO $pdo) use ($userCount, $productCount, $orderCount, $defaultHash): array {
            $userStmt = $pdo->prepare(
                'INSERT IGNORE INTO users (name, email, password_hash, role, status) VALUES (:name, :email, :hash, :role, :status)',
            );

            // Seed fixed admin & test accounts (used by functional & concurrency isolation tests)
            $userStmt->execute([
                'name' => 'Admin User',
                'email' => 'admin@example.com',
                'hash' => $defaultHash,
                'role' => 'admin',
                'status' => 'active',
            ]);

            for ($i = 1; $i <= $userCount; ++$i) {
                $userStmt->execute([
                    'name' => sprintf('Benchmark User %04d', $i),
                    'email' => sprintf('user%d@example.com', $i),
                    'hash' => $defaultHash,
                    'role' => 'user',
                    'status' => ($i % 20 === 0) ? 'inactive' : 'active',
                ]);
            }

            $categories = ['electronics', 'books', 'infrastructure', 'networking', 'storage', 'audio'];
            $productStmt = $pdo->prepare(
                'INSERT IGNORE INTO products (sku, name, description, price_cents, stock, category, active) VALUES (:sku, :name, :desc, :price, :stock, :cat, :active)',
            );

            for ($i = 1; $i <= $productCount; ++$i) {
                $cat = $categories[$i % count($categories)];
                $productStmt->execute([
                    'sku' => sprintf('SKU-%05d', $i),
                    'name' => sprintf('High-Perf %s Unit #%d', ucfirst($cat), $i),
                    'desc' => sprintf('Deterministic catalog item %d in category %s for API performance testing.', $i, $cat),
                    'price' => 999 + (($i * 250) % 50000),
                    'stock' => ($i * 7) % 500,
                    'cat' => $cat,
                    'active' => ($i % 15 === 0) ? 0 : 1,
                ]);
            }

            $userIds = $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 500');
            /** @var list<int> $uIds */
            $uIds = $userIds !== false ? array_map('intval', $userIds->fetchAll(PDO::FETCH_COLUMN)) : [];

            $productRows = $pdo->query('SELECT id, price_cents FROM products ORDER BY id ASC LIMIT 300');
            /** @var list<array{id: int, price_cents: int}> $pRows */
            $pRows = $productRows !== false ? $productRows->fetchAll(PDO::FETCH_ASSOC) : [];

            $statuses = ['pending', 'paid', 'paid', 'shipped', 'cancelled'];
            $orderStmt = $pdo->prepare('INSERT INTO orders (user_id, status, total_cents) VALUES (:uid, :status, :total)');
            $itemStmt = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, unit_price_cents) VALUES (:oid, :pid, :qty, :price)');

            $insertedOrders = 0;
            if ($uIds !== [] && $pRows !== []) {
                for ($i = 1; $i <= $orderCount; ++$i) {
                    $uid = $uIds[$i % count($uIds)];
                    $prod = $pRows[$i % count($pRows)];
                    $qty = ($i % 3) + 1;
                    $unitPrice = (int) $prod['price_cents'];
                    $total = $unitPrice * $qty;

                    $orderStmt->execute([
                        'uid' => $uid,
                        'status' => $statuses[$i % count($statuses)],
                        'total' => $total,
                    ]);
                    $orderId = (int) $pdo->lastInsertId();

                    $itemStmt->execute([
                        'oid' => $orderId,
                        'pid' => (int) $prod['id'],
                        'qty' => $qty,
                        'price' => $unitPrice,
                    ]);
                    ++$insertedOrders;
                }
            }

            return [
                'users' => $userCount + 1,
                'products' => $productCount,
                'orders' => $insertedOrders,
            ];
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Domain\Entities\Order;
use App\Domain\Enums\OrderStatus;
use App\Domain\Interfaces\OrderRepositoryInterface;
use App\Domain\ValueObjects\Money;
use App\Infrastructure\Database\DatabaseManager;

final readonly class PdoOrderRepository implements OrderRepositoryInterface
{
    public function __construct(
        private DatabaseManager $db,
    ) {
    }

    public function recent(int $limit = 10): array
    {
        $safeLimit = max(1, min(100, $limit));
        $rows = $this->db->select(sprintf(
            'SELECT id, user_id, status, total_cents, created_at, updated_at FROM orders ORDER BY id DESC LIMIT %d',
            $safeLimit,
        ));

        return array_map($this->hydrate(...), $rows);
    }

    public function summaryMetrics(): array
    {
        $row = $this->db->selectOne(<<<'SQL'
            SELECT
                COUNT(*) AS total_orders,
                SUM(CASE WHEN status IN ('paid', 'shipped') THEN 1 ELSE 0 END) AS paid_orders,
                COALESCE(SUM(CASE WHEN status IN ('paid', 'shipped') THEN total_cents ELSE 0 END), 0) AS revenue_cents
            FROM orders
        SQL);

        return [
            'total_orders' => isset($row['total_orders']) && is_numeric($row['total_orders']) ? (int) $row['total_orders'] : 0,
            'paid_orders' => isset($row['paid_orders']) && is_numeric($row['paid_orders']) ? (int) $row['paid_orders'] : 0,
            'revenue_cents' => isset($row['revenue_cents']) && is_numeric($row['revenue_cents']) ? (int) $row['revenue_cents'] : 0,
        ];
    }

    public function create(int $userId, Money $total, OrderStatus $status = OrderStatus::PENDING): Order
    {
        $id = $this->db->insert(
            'INSERT INTO orders (user_id, status, total_cents) VALUES (:user_id, :status, :total_cents)',
            [
                'user_id' => $userId,
                'status' => $status->value,
                'total_cents' => $total->cents,
            ],
        );

        $row = $this->db->selectOne(
            'SELECT id, user_id, status, total_cents, created_at, updated_at FROM orders WHERE id = :id LIMIT 1',
            ['id' => $id],
        );

        if ($row === null) {
            throw new \RuntimeException('Created order could not be reloaded.');
        }

        return $this->hydrate($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Order
    {
        return new Order(
            id: is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
            userId: is_numeric($row['user_id'] ?? null) ? (int) $row['user_id'] : 0,
            status: OrderStatus::from(is_string($row['status'] ?? null) ? $row['status'] : 'pending'),
            total: new Money(is_numeric($row['total_cents'] ?? null) ? (int) $row['total_cents'] : 0),
            createdAt: is_string($row['created_at'] ?? null) ? $row['created_at'] : '',
            updatedAt: is_string($row['updated_at'] ?? null) ? $row['updated_at'] : '',
        );
    }
}

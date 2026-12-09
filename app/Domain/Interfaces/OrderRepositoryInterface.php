<?php

declare(strict_types=1);

namespace App\Domain\Interfaces;

use App\Domain\Entities\Order;
use App\Domain\Enums\OrderStatus;
use App\Domain\ValueObjects\Money;

interface OrderRepositoryInterface
{
    /**
     * @return list<Order>
     */
    public function recent(int $limit = 10): array;

    /**
     * @return array{total_orders: int, paid_orders: int, revenue_cents: int}
     */
    public function summaryMetrics(): array;

    public function create(int $userId, Money $total, OrderStatus $status = OrderStatus::PENDING): Order;
}

<?php

declare(strict_types=1);

namespace App\Domain\Entities;

use App\Domain\Enums\OrderStatus;
use App\Domain\ValueObjects\Money;

final readonly class Order
{
    public function __construct(
        public int $id,
        public int $userId,
        public OrderStatus $status,
        public Money $total,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'status' => $this->status->value,
            'total_cents' => $this->total->cents,
            'total' => $this->total->formatted(),
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}

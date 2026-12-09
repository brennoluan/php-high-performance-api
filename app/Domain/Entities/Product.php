<?php

declare(strict_types=1);

namespace App\Domain\Entities;

use App\Domain\ValueObjects\Money;

final readonly class Product
{
    public function __construct(
        public int $id,
        public string $sku,
        public string $name,
        public string $description,
        public Money $price,
        public int $stock,
        public string $category,
        public bool $active,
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
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'price_cents' => $this->price->cents,
            'price' => $this->price->formatted(),
            'currency' => $this->price->currency,
            'stock' => $this->stock,
            'category' => $this->category,
            'active' => $this->active,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}

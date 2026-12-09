<?php

declare(strict_types=1);

namespace App\Application\DTOs;

use App\Domain\ValueObjects\Money;

final readonly class CreateProductDto
{
    public function __construct(
        public string $sku,
        public string $name,
        public string $description,
        public Money $price,
        public int $stock,
        public string $category,
        public bool $active = true,
    ) {
    }
}

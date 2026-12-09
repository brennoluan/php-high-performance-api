<?php

declare(strict_types=1);

namespace App\Domain\Interfaces;

use App\Domain\Entities\Product;
use App\Domain\ValueObjects\Money;
use App\Domain\ValueObjects\Pagination;

interface ProductRepositoryInterface
{
    /**
     * @return array{items: list<Product>, total: int}
     */
    public function paginate(
        Pagination $pagination,
        ?string $category = null,
        ?bool $active = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array;

    public function findById(int $id): ?Product;

    public function create(
        string $sku,
        string $name,
        string $description,
        Money $price,
        int $stock,
        string $category,
        bool $active = true,
    ): Product;

    public function countActive(): int;
}

<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTOs\CreateProductDto;
use App\Domain\Entities\Product;
use App\Domain\Interfaces\ProductRepositoryInterface;

final readonly class CreateProductAction
{
    public function __construct(
        private ProductRepositoryInterface $products,
    ) {
    }

    public function execute(CreateProductDto $dto): Product
    {
        return $this->products->create(
            sku: $dto->sku,
            name: $dto->name,
            description: $dto->description,
            price: $dto->price,
            stock: $dto->stock,
            category: $dto->category,
            active: $dto->active,
        );
    }
}

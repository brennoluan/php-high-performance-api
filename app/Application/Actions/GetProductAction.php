<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Core\Exceptions\NotFoundException;
use App\Domain\Entities\Product;
use App\Domain\Interfaces\ProductRepositoryInterface;

final readonly class GetProductAction
{
    public function __construct(
        private ProductRepositoryInterface $products,
    ) {
    }

    public function execute(int $id): Product
    {
        $product = $this->products->findById($id);
        if ($product === null) {
            throw new NotFoundException(sprintf('Product %d not found.', $id));
        }

        return $product;
    }
}

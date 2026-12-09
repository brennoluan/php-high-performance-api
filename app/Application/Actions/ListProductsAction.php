<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\ValueObjects\Pagination;

final readonly class ListProductsAction
{
    public function __construct(
        private ProductRepositoryInterface $products,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int, total_pages: int}}
     */
    public function execute(
        Pagination $pagination,
        ?string $category = null,
        ?bool $active = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array {
        $result = $this->products->paginate($pagination, $category, $active, $sortBy, $sortDir);

        return [
            'items' => array_map(static fn ($p): array => $p->toArray(), $result['items']),
            'meta' => $pagination->meta($result['total']),
        ];
    }
}

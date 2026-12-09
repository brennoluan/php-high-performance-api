<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Core\Contracts\CacheInterface;
use App\Domain\Entities\Product;
use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\ValueObjects\Money;
use App\Domain\ValueObjects\Pagination;
use JsonException;

/**
 * Cache-aside repository decorator for Products with stampede-protected reads.
 */
final readonly class CachedProductRepository implements ProductRepositoryInterface
{
    public function __construct(
        private ProductRepositoryInterface $inner,
        private CacheInterface $cache,
        private int $ttlSeconds = 60,
    ) {
    }

    public function paginate(
        Pagination $pagination,
        ?string $category = null,
        ?bool $active = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array {
        return $this->inner->paginate($pagination, $category, $active, $sortBy, $sortDir);
    }

    public function findById(int $id): ?Product
    {
        $key = sprintf('product:%d', $id);
        $raw = $this->cache->remember($key, $this->ttlSeconds, function () use ($id): string {
            $product = $this->inner->findById($id);
            if ($product === null) {
                return '__NULL__';
            }

            return $this->serialize($product);
        });

        if ($raw === '__NULL__') {
            return null;
        }

        return $this->deserialize($raw);
    }

    public function create(
        string $sku,
        string $name,
        string $description,
        Money $price,
        int $stock,
        string $category,
        bool $active = true,
    ): Product {
        $product = $this->inner->create($sku, $name, $description, $price, $stock, $category, $active);
        $this->cache->set(sprintf('product:%d', $product->id), $this->serialize($product), $this->ttlSeconds);

        return $product;
    }

    public function countActive(): int
    {
        return $this->inner->countActive();
    }

    private function serialize(Product $product): string
    {
        return json_encode([
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'description' => $product->description,
            'price_cents' => $product->price->cents,
            'stock' => $product->stock,
            'category' => $product->category,
            'active' => $product->active,
            'created_at' => $product->createdAt,
            'updated_at' => $product->updatedAt,
        ], JSON_THROW_ON_ERROR);
    }

    private function deserialize(string $payload): ?Product
    {
        try {
            $data = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($data)) {
            return null;
        }

        return new Product(
            id: is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0,
            sku: is_string($data['sku'] ?? null) ? $data['sku'] : '',
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            description: is_string($data['description'] ?? null) ? $data['description'] : '',
            price: new Money(is_numeric($data['price_cents'] ?? null) ? (int) $data['price_cents'] : 0),
            stock: is_numeric($data['stock'] ?? null) ? (int) $data['stock'] : 0,
            category: is_string($data['category'] ?? null) ? $data['category'] : '',
            active: (bool) ($data['active'] ?? false),
            createdAt: is_string($data['created_at'] ?? null) ? $data['created_at'] : '',
            updatedAt: is_string($data['updated_at'] ?? null) ? $data['updated_at'] : '',
        );
    }
}

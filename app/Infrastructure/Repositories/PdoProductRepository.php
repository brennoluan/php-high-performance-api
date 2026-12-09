<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Core\Exceptions\ConflictException;
use App\Domain\Entities\Product;
use App\Domain\Interfaces\ProductRepositoryInterface;
use App\Domain\ValueObjects\Money;
use App\Domain\ValueObjects\Pagination;
use App\Infrastructure\Database\DatabaseManager;
use PDOException;

final readonly class PdoProductRepository implements ProductRepositoryInterface
{
    private const array ALLOWED_SORT_COLUMNS = [
        'id' => 'id',
        'name' => 'name',
        'price_cents' => 'price_cents',
        'stock' => 'stock',
        'created_at' => 'created_at',
    ];

    public function __construct(
        private DatabaseManager $db,
    ) {
    }

    public function paginate(
        Pagination $pagination,
        ?string $category = null,
        ?bool $active = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array {
        $where = [];
        $params = [];

        if ($category !== null && $category !== '') {
            $where[] = 'category = :category';
            $params['category'] = $category;
        }

        if ($active !== null) {
            $where[] = 'active = :active';
            $params['active'] = $active ? 1 : 0;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $column = self::ALLOWED_SORT_COLUMNS[$sortBy] ?? 'id';
        $direction = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

        $countRow = $this->db->selectOne("SELECT COUNT(*) AS cnt FROM products {$whereSql}", $params);
        $total = isset($countRow['cnt']) && is_numeric($countRow['cnt']) ? (int) $countRow['cnt'] : 0;

        $sql = sprintf(
            'SELECT id, sku, name, description, price_cents, stock, category, active, created_at, updated_at FROM products %s ORDER BY %s %s LIMIT %d OFFSET %d',
            $whereSql,
            $column,
            $direction,
            $pagination->perPage,
            $pagination->offset,
        );

        $rows = $this->db->select($sql, $params);

        return [
            'items' => array_map($this->hydrate(...), $rows),
            'total' => $total,
        ];
    }

    public function findById(int $id): ?Product
    {
        $row = $this->db->selectOne(
            'SELECT id, sku, name, description, price_cents, stock, category, active, created_at, updated_at FROM products WHERE id = :id LIMIT 1',
            ['id' => $id],
        );

        return $row !== null ? $this->hydrate($row) : null;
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
        try {
            $id = $this->db->insert(
                'INSERT INTO products (sku, name, description, price_cents, stock, category, active) VALUES (:sku, :name, :description, :price_cents, :stock, :category, :active)',
                [
                    'sku' => $sku,
                    'name' => $name,
                    'description' => $description,
                    'price_cents' => $price->cents,
                    'stock' => $stock,
                    'category' => $category,
                    'active' => $active ? 1 : 0,
                ],
            );
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new ConflictException(sprintf('Product SKU "%s" already exists.', $sku));
            }
            throw $e;
        }

        $created = $this->findById($id);
        if ($created === null) {
            throw new \RuntimeException('Created product could not be reloaded.');
        }

        return $created;
    }

    public function countActive(): int
    {
        $row = $this->db->selectOne('SELECT COUNT(*) AS cnt FROM products WHERE active = 1');

        return isset($row['cnt']) && is_numeric($row['cnt']) ? (int) $row['cnt'] : 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Product
    {
        return new Product(
            id: is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
            sku: is_string($row['sku'] ?? null) ? $row['sku'] : '',
            name: is_string($row['name'] ?? null) ? $row['name'] : '',
            description: is_string($row['description'] ?? null) ? $row['description'] : '',
            price: new Money(is_numeric($row['price_cents'] ?? null) ? (int) $row['price_cents'] : 0),
            stock: is_numeric($row['stock'] ?? null) ? (int) $row['stock'] : 0,
            category: is_string($row['category'] ?? null) ? $row['category'] : '',
            active: (bool) ($row['active'] ?? false),
            createdAt: is_string($row['created_at'] ?? null) ? $row['created_at'] : '',
            updatedAt: is_string($row['updated_at'] ?? null) ? $row['updated_at'] : '',
        );
    }
}

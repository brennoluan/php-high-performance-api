<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

final readonly class Pagination
{
    public int $page;

    public int $perPage;

    public int $offset;

    public function __construct(int $page = 1, int $perPage = 20, int $maxPerPage = 100)
    {
        $this->page = max(1, $page);
        $this->perPage = max(1, min($maxPerPage, $perPage));
        $this->offset = ($this->page - 1) * $this->perPage;
    }

    /**
     * @return array{page: int, per_page: int, total: int, total_pages: int}
     */
    public function meta(int $total): array
    {
        return [
            'page' => $this->page,
            'per_page' => $this->perPage,
            'total' => $total,
            'total_pages' => $total === 0 ? 0 : (int) ceil($total / $this->perPage),
        ];
    }
}

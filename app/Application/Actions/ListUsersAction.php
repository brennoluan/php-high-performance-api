<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Domain\ValueObjects\Pagination;

final readonly class ListUsersAction
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int, total_pages: int}}
     */
    public function execute(
        Pagination $pagination,
        ?UserStatus $status = null,
        ?UserRole $role = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array {
        $result = $this->users->paginate($pagination, $status, $role, $sortBy, $sortDir);

        return [
            'items' => array_map(static fn ($u): array => $u->toArray(), $result['items']),
            'meta' => $pagination->meta($result['total']),
        ];
    }
}

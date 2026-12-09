<?php

declare(strict_types=1);

namespace App\Domain\Interfaces;

use App\Domain\Entities\User;
use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\ValueObjects\Email;
use App\Domain\ValueObjects\Pagination;

interface UserRepositoryInterface
{
    /**
     * @return array{items: list<User>, total: int}
     */
    public function paginate(
        Pagination $pagination,
        ?UserStatus $status = null,
        ?UserRole $role = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array;

    public function findById(int $id): ?User;

    public function findByEmail(Email $email): ?User;

    public function create(
        string $name,
        Email $email,
        string $passwordHash,
        UserRole $role = UserRole::USER,
        UserStatus $status = UserStatus::ACTIVE,
    ): User;

    public function update(
        int $id,
        ?string $name = null,
        ?Email $email = null,
        ?UserRole $role = null,
        ?UserStatus $status = null,
    ): ?User;

    public function delete(int $id): bool;

    public function countActive(): int;
}

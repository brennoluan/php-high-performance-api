<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTOs\CreateUserDto;
use App\Domain\Entities\User;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Infrastructure\Security\PasswordHasher;

final readonly class CreateUserAction
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordHasher $hasher,
    ) {
    }

    public function execute(CreateUserDto $dto): User
    {
        return $this->users->create(
            name: $dto->name,
            email: $dto->email,
            passwordHash: $this->hasher->hash($dto->password),
            role: $dto->role,
            status: $dto->status,
        );
    }
}

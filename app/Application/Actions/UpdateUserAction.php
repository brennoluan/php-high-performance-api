<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTOs\UpdateUserDto;
use App\Core\Exceptions\NotFoundException;
use App\Domain\Entities\User;
use App\Domain\Interfaces\UserRepositoryInterface;

final readonly class UpdateUserAction
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    public function execute(int $id, UpdateUserDto $dto): User
    {
        $existing = $this->users->findById($id);
        if ($existing === null) {
            throw new NotFoundException(sprintf('User %d not found.', $id));
        }

        $updated = $this->users->update(
            id: $id,
            name: $dto->name,
            email: $dto->email,
            role: $dto->role,
            status: $dto->status,
        );

        if ($updated === null) {
            throw new NotFoundException(sprintf('User %d not found.', $id));
        }

        return $updated;
    }
}

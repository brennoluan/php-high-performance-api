<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Core\Exceptions\NotFoundException;
use App\Domain\Interfaces\UserRepositoryInterface;

final readonly class DeleteUserAction
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    public function execute(int $id): void
    {
        if (!$this->users->delete($id)) {
            throw new NotFoundException(sprintf('User %d not found.', $id));
        }
    }
}

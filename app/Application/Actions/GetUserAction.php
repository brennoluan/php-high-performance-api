<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Core\Exceptions\NotFoundException;
use App\Domain\Entities\User;
use App\Domain\Interfaces\UserRepositoryInterface;

final readonly class GetUserAction
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    public function execute(int $id): User
    {
        $user = $this->users->findById($id);
        if ($user === null) {
            throw new NotFoundException(sprintf('User %d not found.', $id));
        }

        return $user;
    }
}

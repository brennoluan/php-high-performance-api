<?php

declare(strict_types=1);

namespace App\Application\DTOs;

use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\ValueObjects\Email;

final readonly class CreateUserDto
{
    public function __construct(
        public string $name,
        public Email $email,
        public string $password,
        public UserRole $role = UserRole::USER,
        public UserStatus $status = UserStatus::ACTIVE,
    ) {
    }
}

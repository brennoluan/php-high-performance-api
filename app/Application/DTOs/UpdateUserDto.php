<?php

declare(strict_types=1);

namespace App\Application\DTOs;

use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\ValueObjects\Email;

final readonly class UpdateUserDto
{
    public function __construct(
        public ?string $name = null,
        public ?Email $email = null,
        public ?UserRole $role = null,
        public ?UserStatus $status = null,
    ) {
    }
}

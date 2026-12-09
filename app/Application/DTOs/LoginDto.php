<?php

declare(strict_types=1);

namespace App\Application\DTOs;

use App\Domain\ValueObjects\Email;

final readonly class LoginDto
{
    public function __construct(
        public Email $email,
        public string $password,
    ) {
    }
}

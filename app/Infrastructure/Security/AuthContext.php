<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Enums\UserRole;

/**
 * Immutable request-scoped authenticated principal attached to Request attributes.
 */
final readonly class AuthContext
{
    public function __construct(
        public int $userId,
        public string $email,
        public UserRole $role,
        public int $issuedAt,
        public int $expiresAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'email' => $this->email,
            'role' => $this->role->value,
            'iat' => $this->issuedAt,
            'exp' => $this->expiresAt,
        ];
    }
}

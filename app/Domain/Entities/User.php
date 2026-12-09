<?php

declare(strict_types=1);

namespace App\Domain\Entities;

use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\ValueObjects\Email;

final readonly class User
{
    public function __construct(
        public int $id,
        public string $name,
        public Email $email,
        public string $passwordHash,
        public UserRole $role,
        public UserStatus $status,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email->value,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}

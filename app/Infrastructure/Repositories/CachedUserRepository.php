<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Core\Contracts\CacheInterface;
use App\Domain\Entities\User;
use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Domain\ValueObjects\Email;
use App\Domain\ValueObjects\Pagination;
use JsonException;

/**
 * Cache-aside repository decorator for User lookups with write-through invalidation.
 */
final readonly class CachedUserRepository implements UserRepositoryInterface
{
    public function __construct(
        private UserRepositoryInterface $inner,
        private CacheInterface $cache,
        private int $ttlSeconds = 60,
    ) {
    }

    public function paginate(
        Pagination $pagination,
        ?UserStatus $status = null,
        ?UserRole $role = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array {
        return $this->inner->paginate($pagination, $status, $role, $sortBy, $sortDir);
    }

    public function findById(int $id): ?User
    {
        $key = sprintf('user:%d', $id);
        $cached = $this->cache->get($key);

        if ($cached !== null) {
            return $this->deserialize($cached);
        }

        $user = $this->inner->findById($id);
        if ($user !== null) {
            $this->cache->set($key, $this->serialize($user), $this->ttlSeconds);
        }

        return $user;
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->inner->findByEmail($email);
    }

    public function create(
        string $name,
        Email $email,
        string $passwordHash,
        UserRole $role = UserRole::USER,
        UserStatus $status = UserStatus::ACTIVE,
    ): User {
        $user = $this->inner->create($name, $email, $passwordHash, $role, $status);
        $this->cache->set(sprintf('user:%d', $user->id), $this->serialize($user), $this->ttlSeconds);

        return $user;
    }

    public function update(
        int $id,
        ?string $name = null,
        ?Email $email = null,
        ?UserRole $role = null,
        ?UserStatus $status = null,
    ): ?User {
        $user = $this->inner->update($id, $name, $email, $role, $status);
        $this->cache->delete(sprintf('user:%d', $id));
        if ($user !== null) {
            $this->cache->set(sprintf('user:%d', $id), $this->serialize($user), $this->ttlSeconds);
        }

        return $user;
    }

    public function delete(int $id): bool
    {
        $deleted = $this->inner->delete($id);
        $this->cache->delete(sprintf('user:%d', $id));

        return $deleted;
    }

    public function countActive(): int
    {
        return $this->inner->countActive();
    }

    private function serialize(User $user): string
    {
        return json_encode([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email->value,
            'role' => $user->role->value,
            'status' => $user->status->value,
            'created_at' => $user->createdAt,
            'updated_at' => $user->updatedAt,
        ], JSON_THROW_ON_ERROR);
    }

    private function deserialize(string $payload): ?User
    {
        try {
            $data = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($data)) {
            return null;
        }

        return new User(
            id: is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0,
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            email: new Email(is_string($data['email'] ?? null) ? $data['email'] : 'invalid@example.com'),
            passwordHash: '',
            role: UserRole::from(is_string($data['role'] ?? null) ? $data['role'] : 'user'),
            status: UserStatus::from(is_string($data['status'] ?? null) ? $data['status'] : 'active'),
            createdAt: is_string($data['created_at'] ?? null) ? $data['created_at'] : '',
            updatedAt: is_string($data['updated_at'] ?? null) ? $data['updated_at'] : '',
        );
    }
}

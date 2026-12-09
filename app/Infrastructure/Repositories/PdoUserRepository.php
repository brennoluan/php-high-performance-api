<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Core\Exceptions\ConflictException;
use App\Domain\Entities\User;
use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Domain\ValueObjects\Email;
use App\Domain\ValueObjects\Pagination;
use App\Infrastructure\Database\DatabaseManager;
use PDOException;

final readonly class PdoUserRepository implements UserRepositoryInterface
{
    private const array ALLOWED_SORT_COLUMNS = [
        'id' => 'id',
        'name' => 'name',
        'email' => 'email',
        'created_at' => 'created_at',
    ];

    public function __construct(
        private DatabaseManager $db,
    ) {
    }

    public function paginate(
        Pagination $pagination,
        ?UserStatus $status = null,
        ?UserRole $role = null,
        string $sortBy = 'id',
        string $sortDir = 'DESC',
    ): array {
        $where = [];
        $params = [];

        if ($status !== null) {
            $where[] = 'status = :status';
            $params['status'] = $status->value;
        }

        if ($role !== null) {
            $where[] = 'role = :role';
            $params['role'] = $role->value;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $column = self::ALLOWED_SORT_COLUMNS[$sortBy] ?? 'id';
        $direction = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

        $countRow = $this->db->selectOne("SELECT COUNT(*) AS cnt FROM users {$whereSql}", $params);
        $total = isset($countRow['cnt']) && is_numeric($countRow['cnt']) ? (int) $countRow['cnt'] : 0;

        $sql = sprintf(
            'SELECT id, name, email, password_hash, role, status, created_at, updated_at FROM users %s ORDER BY %s %s LIMIT %d OFFSET %d',
            $whereSql,
            $column,
            $direction,
            $pagination->perPage,
            $pagination->offset,
        );

        $rows = $this->db->select($sql, $params);

        return [
            'items' => array_map($this->hydrate(...), $rows),
            'total' => $total,
        ];
    }

    public function findById(int $id): ?User
    {
        $row = $this->db->selectOne(
            'SELECT id, name, email, password_hash, role, status, created_at, updated_at FROM users WHERE id = :id LIMIT 1',
            ['id' => $id],
        );

        return $row !== null ? $this->hydrate($row) : null;
    }

    public function findByEmail(Email $email): ?User
    {
        $row = $this->db->selectOne(
            'SELECT id, name, email, password_hash, role, status, created_at, updated_at FROM users WHERE email = :email LIMIT 1',
            ['email' => $email->value],
        );

        return $row !== null ? $this->hydrate($row) : null;
    }

    public function create(
        string $name,
        Email $email,
        string $passwordHash,
        UserRole $role = UserRole::USER,
        UserStatus $status = UserStatus::ACTIVE,
    ): User {
        try {
            $id = $this->db->insert(
                'INSERT INTO users (name, email, password_hash, role, status) VALUES (:name, :email, :password_hash, :role, :status)',
                [
                    'name' => $name,
                    'email' => $email->value,
                    'password_hash' => $passwordHash,
                    'role' => $role->value,
                    'status' => $status->value,
                ],
            );
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new ConflictException(sprintf('A user with email "%s" already exists.', $email->value));
            }
            throw $e;
        }

        $created = $this->findById($id);
        if ($created === null) {
            throw new \RuntimeException('Created user could not be reloaded.');
        }

        return $created;
    }

    public function update(
        int $id,
        ?string $name = null,
        ?Email $email = null,
        ?UserRole $role = null,
        ?UserStatus $status = null,
    ): ?User {
        $sets = [];
        $params = ['id' => $id];

        if ($name !== null) {
            $sets[] = 'name = :name';
            $params['name'] = $name;
        }
        if ($email !== null) {
            $sets[] = 'email = :email';
            $params['email'] = $email->value;
        }
        if ($role !== null) {
            $sets[] = 'role = :role';
            $params['role'] = $role->value;
        }
        if ($status !== null) {
            $sets[] = 'status = :status';
            $params['status'] = $status->value;
        }

        if ($sets !== []) {
            try {
                $this->db->execute(
                    sprintf('UPDATE users SET %s WHERE id = :id', implode(', ', $sets)),
                    $params,
                    'update',
                );
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    throw new ConflictException('Email is already in use by another user.');
                }
                throw $e;
            }
        }

        return $this->findById($id);
    }

    public function delete(int $id): bool
    {
        return $this->db->execute('DELETE FROM users WHERE id = :id', ['id' => $id], 'delete') > 0;
    }

    public function countActive(): int
    {
        $row = $this->db->selectOne("SELECT COUNT(*) AS cnt FROM users WHERE status = 'active'");

        return isset($row['cnt']) && is_numeric($row['cnt']) ? (int) $row['cnt'] : 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): User
    {
        return new User(
            id: is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
            name: is_string($row['name'] ?? null) ? $row['name'] : '',
            email: new Email(is_string($row['email'] ?? null) ? $row['email'] : 'invalid@example.com'),
            passwordHash: is_string($row['password_hash'] ?? null) ? $row['password_hash'] : '',
            role: UserRole::from(is_string($row['role'] ?? null) ? $row['role'] : 'user'),
            status: UserStatus::from(is_string($row['status'] ?? null) ? $row['status'] : 'active'),
            createdAt: is_string($row['created_at'] ?? null) ? $row['created_at'] : '',
            updatedAt: is_string($row['updated_at'] ?? null) ? $row['updated_at'] : '',
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Application\Validators;

use App\Application\DTOs\CreateProductDto;
use App\Application\DTOs\CreateUserDto;
use App\Application\DTOs\LoginDto;
use App\Application\DTOs\UpdateUserDto;
use App\Core\Exceptions\ValidationException;
use App\Domain\Enums\UserRole;
use App\Domain\Enums\UserStatus;
use App\Domain\ValueObjects\Email;
use App\Domain\ValueObjects\Money;
use InvalidArgumentException;

final readonly class RequestValidator
{
    /**
     * @param array<string, mixed> $data
     */
    public function validateCreateUser(array $data): CreateUserDto
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        if (strlen($name) < 2 || strlen($name) > 120) {
            $errors['name'][] = 'Name must be between 2 and 120 characters.';
        }

        $emailRaw = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        $email = null;
        try {
            $email = new Email($emailRaw);
        } catch (InvalidArgumentException) {
            $errors['email'][] = 'A valid email address is required.';
        }

        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        if (strlen($password) < 8 || strlen($password) > 128) {
            $errors['password'][] = 'Password must be between 8 and 128 characters.';
        }

        $roleRaw = is_string($data['role'] ?? null) ? strtolower(trim($data['role'])) : 'user';
        $role = UserRole::tryFrom($roleRaw);
        if ($role === null) {
            $errors['role'][] = 'Role must be one of: user, admin.';
        }

        $statusRaw = is_string($data['status'] ?? null) ? strtolower(trim($data['status'])) : 'active';
        $status = UserStatus::tryFrom($statusRaw);
        if ($status === null) {
            $errors['status'][] = 'Status must be one of: active, inactive.';
        }

        if ($errors !== [] || $email === null || $role === null || $status === null) {
            throw new ValidationException($errors);
        }

        return new CreateUserDto($name, $email, $password, $role, $status);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function validateUpdateUser(array $data): UpdateUserDto
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $name = null;
        $email = null;
        $role = null;
        $status = null;

        if (array_key_exists('name', $data)) {
            $candidate = is_string($data['name']) ? trim($data['name']) : '';
            if (strlen($candidate) < 2 || strlen($candidate) > 120) {
                $errors['name'][] = 'Name must be between 2 and 120 characters.';
            } else {
                $name = $candidate;
            }
        }

        if (array_key_exists('email', $data)) {
            $candidate = is_string($data['email']) ? trim($data['email']) : '';
            try {
                $email = new Email($candidate);
            } catch (InvalidArgumentException) {
                $errors['email'][] = 'Email must be a valid email address.';
            }
        }

        if (array_key_exists('role', $data)) {
            $candidate = is_string($data['role']) ? UserRole::tryFrom(strtolower(trim($data['role']))) : null;
            if ($candidate === null) {
                $errors['role'][] = 'Role must be one of: user, admin.';
            } else {
                $role = $candidate;
            }
        }

        if (array_key_exists('status', $data)) {
            $candidate = is_string($data['status']) ? UserStatus::tryFrom(strtolower(trim($data['status']))) : null;
            if ($candidate === null) {
                $errors['status'][] = 'Status must be one of: active, inactive.';
            } else {
                $status = $candidate;
            }
        }

        if ($name === null && $email === null && $role === null && $status === null && $errors === []) {
            $errors['body'] = ['At least one updatable field (name, email, role, status) must be provided.'];
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new UpdateUserDto($name, $email, $role, $status);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function validateCreateProduct(array $data): CreateProductDto
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        $sku = is_string($data['sku'] ?? null) ? strtoupper(trim($data['sku'])) : '';
        if ($sku === '' || strlen($sku) > 64 || preg_match('/^[A-Z0-9_-]+$/', $sku) !== 1) {
            $errors['sku'][] = 'SKU must be 1-64 uppercase alphanumeric characters, hyphens, or underscores.';
        }

        $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        if (strlen($name) < 2 || strlen($name) > 160) {
            $errors['name'][] = 'Name must be between 2 and 160 characters.';
        }

        $description = is_string($data['description'] ?? null) ? trim($data['description']) : '';
        if (strlen($description) > 2000) {
            $errors['description'][] = 'Description must not exceed 2000 characters.';
        }

        $priceCents = $data['price_cents'] ?? null;
        if (!is_int($priceCents) || $priceCents < 1) {
            $errors['price_cents'][] = 'price_cents must be a positive integer.';
        }

        $stock = $data['stock'] ?? 0;
        if (!is_int($stock) || $stock < 0) {
            $errors['stock'][] = 'stock must be a non-negative integer.';
        }

        $category = is_string($data['category'] ?? null) ? trim($data['category']) : '';
        if ($category === '' || strlen($category) > 80) {
            $errors['category'][] = 'Category is required and must be at most 80 characters.';
        }

        $active = isset($data['active']) ? (bool) $data['active'] : true;

        if ($errors !== [] || !is_int($priceCents) || !is_int($stock)) {
            throw new ValidationException($errors);
        }

        return new CreateProductDto(
            sku: $sku,
            name: $name,
            description: $description,
            price: new Money($priceCents),
            stock: $stock,
            category: $category,
            active: $active,
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function validateLogin(array $data): LoginDto
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $email = null;

        $emailRaw = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        try {
            $email = new Email($emailRaw);
        } catch (InvalidArgumentException) {
            $errors['email'][] = 'Valid email is required.';
        }

        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        if ($password === '') {
            $errors['password'][] = 'Password is required.';
        }

        if ($errors !== [] || $email === null) {
            throw new ValidationException($errors);
        }

        return new LoginDto($email, $password);
    }
}

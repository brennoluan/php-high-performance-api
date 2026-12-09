<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTOs\LoginDto;
use App\Core\Exceptions\UnauthorizedException;
use App\Domain\Enums\UserStatus;
use App\Domain\Interfaces\UserRepositoryInterface;
use App\Infrastructure\Security\JwtTokenService;
use App\Infrastructure\Security\PasswordHasher;

final readonly class LoginAction
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordHasher $hasher,
        private JwtTokenService $jwt,
    ) {
    }

    /**
     * @return array{access_token: string, token_type: string, user: array<string, mixed>}
     */
    public function execute(LoginDto $dto): array
    {
        $user = $this->users->findByEmail($dto->email);
        if (
            $user === null
            || $user->status !== UserStatus::ACTIVE
            || !$this->hasher->verify($dto->password, $user->passwordHash)
        ) {
            throw new UnauthorizedException('Invalid email or password.');
        }

        $token = $this->jwt->issue($user->id, $user->email->value, $user->role);

        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->toArray(),
        ];
    }
}

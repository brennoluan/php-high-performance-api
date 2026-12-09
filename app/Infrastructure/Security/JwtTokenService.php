<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Core\Exceptions\UnauthorizedException;
use App\Domain\Enums\UserRole;
use JsonException;
use RuntimeException;

/**
 * Lightweight HMAC-SHA256 JWT service with constant-time signature verification.
 */
final readonly class JwtTokenService
{
    public function __construct(
        private string $secret,
        private string $issuer = 'php-high-performance-api',
        private int $ttlSeconds = 3600,
    ) {
        if (strlen($secret) < 16) {
            throw new RuntimeException('JWT_SECRET must be configured with at least 16 characters.');
        }
    }

    public function issue(int $userId, string $email, UserRole $role, ?int $ttlSeconds = null): string
    {
        $now = time();
        $exp = $now + ($ttlSeconds ?? $this->ttlSeconds);

        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $this->base64UrlEncode(json_encode([
            'iss' => $this->issuer,
            'sub' => $userId,
            'email' => $email,
            'role' => $role->value,
            'iat' => $now,
            'exp' => $exp,
        ], JSON_THROW_ON_ERROR));

        $signature = $this->base64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, $this->secret, true));

        return $header . '.' . $payload . '.' . $signature;
    }

    public function verify(string $token): AuthContext
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new UnauthorizedException('Malformed authentication token.');
        }

        [$encodedHeader, $encodedPayload, $encodedSig] = $parts;

        $expectedSig = $this->base64UrlEncode(
            hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $this->secret, true),
        );

        if (!hash_equals($expectedSig, $encodedSig)) {
            throw new UnauthorizedException('Invalid token signature.');
        }

        try {
            $header = json_decode($this->base64UrlDecode($encodedHeader), true, 16, JSON_THROW_ON_ERROR);
            $payload = json_decode($this->base64UrlDecode($encodedPayload), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UnauthorizedException('Malformed token encoding.');
        }

        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256' || !is_array($payload)) {
            throw new UnauthorizedException('Unsupported token algorithm.');
        }

        $exp = isset($payload['exp']) && is_int($payload['exp']) ? $payload['exp'] : 0;
        if ($exp <= time()) {
            throw new UnauthorizedException('Authentication token has expired.');
        }

        $sub = $payload['sub'] ?? null;
        $email = $payload['email'] ?? null;
        $roleRaw = $payload['role'] ?? null;
        $iat = isset($payload['iat']) && is_int($payload['iat']) ? $payload['iat'] : 0;

        if (!is_int($sub) || !is_string($email) || !is_string($roleRaw)) {
            throw new UnauthorizedException('Incomplete token claims.');
        }

        $role = UserRole::tryFrom($roleRaw);
        if ($role === null) {
            throw new UnauthorizedException('Invalid role claim in token.');
        }

        return new AuthContext(
            userId: $sub,
            email: $email,
            role: $role,
            issuedAt: $iat,
            expiresAt: $exp,
        );
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new UnauthorizedException('Invalid base64url token segment.');
        }

        return $decoded;
    }
}

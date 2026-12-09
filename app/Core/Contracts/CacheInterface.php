<?php

declare(strict_types=1);

namespace App\Core\Contracts;

interface CacheInterface
{
    public function get(string $key): ?string;

    public function set(string $key, string $value, int $ttlSeconds = 60): bool;

    public function delete(string $key): bool;

    /**
     * Fetch from cache or compute with stampede protection.
     *
     * @param callable(): string $resolver
     */
    public function remember(string $key, int $ttlSeconds, callable $resolver): string;

    public function increment(string $key, int $by = 1, int $ttlSeconds = 0): int;

    public function ping(): bool;
}

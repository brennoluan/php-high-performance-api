<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use App\Runtime\Redis\RedisPoolInterface;
use Redis;

/**
 * Atomic Redis Lua fixed-window rate limiter safe under high concurrency.
 */
final readonly class RedisRateLimiter
{
    private const string LUA_SCRIPT = <<<'LUA'
        local current = redis.call("INCR", KEYS[1])
        if current == 1 then
            redis.call("EXPIRE", KEYS[1], ARGV[1])
        end
        local ttl = redis.call("TTL", KEYS[1])
        if ttl < 0 then
            ttl = tonumber(ARGV[1])
            redis.call("EXPIRE", KEYS[1], ttl)
        end
        return {current, ttl}
    LUA;

    public function __construct(
        private RedisPoolInterface $pool,
        private string $prefix = 'ratelimit:',
    ) {
    }

    /**
     * @return array{allowed: bool, limit: int, remaining: int, reset_after: int}
     */
    public function attempt(string $identifier, int $maxRequests, int $windowSeconds): array
    {
        $key = $this->prefix . hash('xxh128', $identifier);

        /** @var array{0: int, 1: int} $result */
        $result = $this->pool->withConnection(static function (Redis $redis) use ($key, $windowSeconds): array {
            $raw = $redis->eval(self::LUA_SCRIPT, [$key, (string) $windowSeconds], 1);
            if (!is_array($raw) || count($raw) < 2) {
                return [1, $windowSeconds];
            }

            $c = isset($raw[0]) && is_numeric($raw[0]) ? (int) $raw[0] : 1;
            $t = isset($raw[1]) && is_numeric($raw[1]) ? max(1, (int) $raw[1]) : $windowSeconds;

            return [$c, $t];
        });

        [$count, $ttl] = $result;
        $remaining = max(0, $maxRequests - $count);

        return [
            'allowed' => $count <= $maxRequests,
            'limit' => $maxRequests,
            'remaining' => $remaining,
            'reset_after' => $ttl,
        ];
    }
}

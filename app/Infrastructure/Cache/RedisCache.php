<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use App\Core\Contracts\CacheInterface;
use App\Core\Contracts\MetricsRegistryInterface;
use App\Runtime\Redis\RedisPoolInterface;
use Redis;
use Throwable;

/**
 * Coroutine-safe Redis cache with bounded metrics labels and lock-based stampede protection.
 */
final readonly class RedisCache implements CacheInterface
{
    public function __construct(
        private RedisPoolInterface $pool,
        private MetricsRegistryInterface $metrics,
        private string $prefix = 'api:',
        private string $cacheLabel = 'default',
    ) {
    }

    public function forNamespace(string $cacheLabel): self
    {
        return new self($this->pool, $this->metrics, $this->prefix, $cacheLabel);
    }

    public function get(string $key): ?string
    {
        $raw = $this->pool->withConnection(fn (Redis $redis): mixed => $redis->get($this->prefix . $key));

        if (is_string($raw)) {
            $this->metrics->incrementCounter('redis_cache_hits_total', ['cache' => $this->cacheLabel]);

            return $raw;
        }

        $this->metrics->incrementCounter('redis_cache_misses_total', ['cache' => $this->cacheLabel]);

        return null;
    }

    public function set(string $key, string $value, int $ttlSeconds = 60): bool
    {
        return $this->pool->withConnection(function (Redis $redis) use ($key, $value, $ttlSeconds): bool {
            if ($ttlSeconds > 0) {
                return (bool) $redis->setex($this->prefix . $key, $ttlSeconds, $value);
            }

            return (bool) $redis->set($this->prefix . $key, $value);
        });
    }

    public function delete(string $key): bool
    {
        return $this->pool->withConnection(fn (Redis $redis): bool => $redis->del($this->prefix . $key) > 0);
    }

    public function remember(string $key, int $ttlSeconds, callable $resolver): string
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }

        $lockKey = $this->prefix . 'lock:' . $key;
        $lockToken = bin2hex(random_bytes(8));

        $acquired = $this->pool->withConnection(
            static fn (Redis $redis): bool => (bool) $redis->set($lockKey, $lockToken, ['NX', 'PX' => 3000]),
        );

        if (!$acquired) {
            // Brief non-blocking wait (yields coroutine in OpenSwoole) to coalesce stampeding callers
            for ($attempt = 0; $attempt < 4; ++$attempt) {
                $this->sleepMs(15);
                $retry = $this->pool->withConnection(fn (Redis $redis): mixed => $redis->get($this->prefix . $key));
                if (is_string($retry)) {
                    $this->metrics->incrementCounter('redis_cache_hits_total', ['cache' => $this->cacheLabel]);

                    return $retry;
                }
            }

            return $resolver();
        }

        try {
            $value = $resolver();
            $this->set($key, $value, $ttlSeconds);

            return $value;
        } finally {
            $this->releaseLock($lockKey, $lockToken);
        }
    }

    public function increment(string $key, int $by = 1, int $ttlSeconds = 0): int
    {
        return $this->pool->withConnection(function (Redis $redis) use ($key, $by, $ttlSeconds): int {
            $fullKey = $this->prefix . $key;
            $val = $by === 1 ? $redis->incr($fullKey) : $redis->incrBy($fullKey, $by);
            if ($ttlSeconds > 0 && $val === $by) {
                $redis->expire($fullKey, $ttlSeconds);
            }

            return is_int($val) ? $val : (int) $val;
        });
    }

    public function ping(): bool
    {
        try {
            return $this->pool->withConnection(static function (Redis $redis): bool {
                $res = $redis->ping();

                return $res === true || $res === '+PONG' || $res === 'PONG';
            });
        } catch (Throwable) {
            return false;
        }
    }

    private function releaseLock(string $lockKey, string $lockToken): void
    {
        $lua = <<<'LUA'
            if redis.call("GET", KEYS[1]) == ARGV[1] then
                return redis.call("DEL", KEYS[1])
            end
            return 0
        LUA;

        try {
            $this->pool->withConnection(static fn (Redis $redis): mixed => $redis->eval($lua, [$lockKey, $lockToken], 1));
        } catch (Throwable) {
            // Lock expires automatically via PX TTL
        }
    }

    private function sleepMs(int $ms): void
    {
        if (extension_loaded('openswoole') && \OpenSwoole\Coroutine::getCid() > 0) {
            \OpenSwoole\Coroutine::usleep($ms * 1000);

            return;
        }

        usleep($ms * 1000);
    }
}

<?php

declare(strict_types=1);

use App\Core\Support\Env;

return [
    'host' => Env::string('REDIS_HOST', 'redis'),
    'port' => Env::int('REDIS_PORT', 6379),
    'password' => Env::string('REDIS_PASSWORD', ''),
    'database' => Env::int('REDIS_DATABASE', 0),
    'timeout' => Env::float('REDIS_POOL_TIMEOUT', 2.0),
    'pool' => [
        'size' => Env::int('REDIS_POOL_SIZE', 16),
        'timeout' => Env::float('REDIS_POOL_TIMEOUT', 2.0),
        'max_idle_time' => Env::int('REDIS_POOL_MAX_IDLE_TIME', 60),
    ],
    'default_ttl' => Env::int('REDIS_CACHE_TTL', 60),
];

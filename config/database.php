<?php

declare(strict_types=1);

use App\Core\Support\Env;

return [
    'host' => Env::string('DB_HOST', 'mysql'),
    'port' => Env::int('DB_PORT', 3306),
    'database' => Env::string('DB_DATABASE', 'high_perf_api'),
    'username' => Env::string('DB_USERNAME', 'api_user'),
    'password' => Env::string('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
    'pool' => [
        'size' => Env::int('DB_POOL_SIZE', 16),
        'timeout' => Env::float('DB_POOL_TIMEOUT', 3.0),
        'max_idle_time' => Env::int('DB_POOL_MAX_IDLE_TIME', 60),
        'max_lifetime' => Env::int('DB_POOL_MAX_LIFETIME', 1800),
    ],
    'slow_query_ms' => Env::float('DB_SLOW_QUERY_MS', 100.0),
];

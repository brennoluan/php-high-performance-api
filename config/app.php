<?php

declare(strict_types=1);

use App\Core\Support\Env;

return [
    'name' => Env::string('APP_NAME', 'php-high-performance-api'),
    'env' => Env::string('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'timezone' => Env::string('APP_TIMEZONE', 'UTC'),
    'version' => Env::string('APP_VERSION', '1.0.0'),
    'mock_upstream_url' => Env::string('MOCK_UPSTREAM_URL', 'http://mock-upstream:8082'),
    'mock_upstream_timeout' => Env::float('MOCK_UPSTREAM_TIMEOUT', 1.5),
];

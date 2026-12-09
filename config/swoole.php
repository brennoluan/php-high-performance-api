<?php

declare(strict_types=1);

use App\Core\Support\Env;

return [
    'host' => Env::string('SWOOLE_HOST', '0.0.0.0'),
    'port' => Env::int('SWOOLE_PORT', 9501),
    'worker_num' => Env::int('SWOOLE_WORKERS', 4),
    'max_request' => Env::int('SWOOLE_MAX_REQUEST', 10000),
    'max_coroutine' => Env::int('SWOOLE_MAX_COROUTINE', 3000),
    'max_wait_time' => Env::int('SWOOLE_MAX_WAIT_TIME', 10),
    'package_max_length' => Env::int('SWOOLE_PACKAGE_MAX_LENGTH', 2 * 1024 * 1024),
    'use_fiber_context' => Env::bool('SWOOLE_USE_FIBER_CONTEXT', false),
    'memory_limit' => Env::string('SWOOLE_MEMORY_LIMIT', '256M'),
];

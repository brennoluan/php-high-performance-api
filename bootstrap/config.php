<?php

declare(strict_types=1);

use App\Core\Support\Config;
use App\Core\Support\Env;

$basePath = dirname(__DIR__);
Env::loadFile($basePath . '/.env');

return new Config([
    'app' => require $basePath . '/config/app.php',
    'database' => require $basePath . '/config/database.php',
    'redis' => require $basePath . '/config/redis.php',
    'swoole' => require $basePath . '/config/swoole.php',
    'logging' => require $basePath . '/config/logging.php',
    'metrics' => require $basePath . '/config/metrics.php',
    'security' => require $basePath . '/config/security.php',
]);

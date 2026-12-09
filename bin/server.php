#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Core\Application\Application;
use App\Core\Support\Config;
use App\Infrastructure\Logging\JsonLogger;
use App\Runtime\Database\PdoPoolInterface;
use App\Runtime\Metrics\MetricsStorageInterface;
use App\Runtime\Redis\RedisPoolInterface;
use App\Runtime\Swoole\Server;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!extension_loaded('openswoole')) {
    fwrite(STDERR, "ERROR: ext-openswoole is required to run bin/server.php.\n");
    exit(1);
}

$_ENV['APP_RUNTIME'] = 'openswoole';
putenv('APP_RUNTIME=openswoole');

/** @var Config $config */
$config = require dirname(__DIR__) . '/bootstrap/config.php';

date_default_timezone_set($config->string('app.timezone', 'UTC'));

$logger = new JsonLogger(
    minLevel: $config->string('logging.level', 'info'),
    stream: $config->string('logging.stream', 'php://stdout'),
);

/** @var callable(?Config, ?MetricsStorageInterface): Application $appFactory */
$appFactory = require dirname(__DIR__) . '/bootstrap/app.php';

$server = new Server(
    config: $config,
    logger: $logger,
    appFactory: $appFactory,
    poolServiceIds: [
        PdoPoolInterface::class,
        RedisPoolInterface::class,
    ],
);

$server->start();

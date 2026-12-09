<?php

declare(strict_types=1);

use App\Core\Container\Container;
use App\Core\Support\Config;
use App\Runtime\Metrics\MetricsStorageInterface;

return static function (?Config $config = null, ?MetricsStorageInterface $metricsStorage = null): Container {
    if ($config === null) {
        /** @var Config $loadedConfig */
        $loadedConfig = require __DIR__ . '/config.php';
        $config = $loadedConfig;
    }
    $container = new Container();

    /** @var callable(Container, Config, ?MetricsStorageInterface): void $registerProviders */
    $registerProviders = require __DIR__ . '/providers.php';
    $registerProviders($container, $config, $metricsStorage);

    return $container;
};

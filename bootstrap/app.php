<?php

declare(strict_types=1);

use App\Core\Application\Application;
use App\Core\Container\Container;
use App\Core\Contracts\RouterInterface;
use App\Core\Middleware\CorsMiddleware;
use App\Core\Middleware\ExceptionHandlerMiddleware;
use App\Core\Middleware\MetricsMiddleware;
use App\Core\Middleware\RequestIdMiddleware;
use App\Core\Middleware\RequestLoggingMiddleware;
use App\Core\Middleware\SecurityHeadersMiddleware;
use App\Core\Support\Config;
use App\Runtime\Metrics\MetricsStorageInterface;

return static function (?Config $config = null, ?MetricsStorageInterface $metricsStorage = null): Application {
    /** @var callable(?Config, ?MetricsStorageInterface): Container $buildContainer */
    $buildContainer = require __DIR__ . '/container.php';
    $container = $buildContainer($config, $metricsStorage);

    $router = $container->make(RouterInterface::class);

    /** @var callable(RouterInterface): void $registerRoutes */
    $registerRoutes = require __DIR__ . '/routes.php';
    $registerRoutes($router);

    $app = new Application($container, $router);
    $app->addMiddleware(RequestIdMiddleware::class);
    $app->addMiddleware(MetricsMiddleware::class);
    $app->addMiddleware(RequestLoggingMiddleware::class);
    $app->addMiddleware(SecurityHeadersMiddleware::class);
    $app->addMiddleware(CorsMiddleware::class);
    $app->addMiddleware(ExceptionHandlerMiddleware::class);

    return $app;
};

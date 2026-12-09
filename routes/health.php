<?php

declare(strict_types=1);

use App\Core\Contracts\RouterInterface;
use App\Presentation\Controllers\HealthController;
use App\Presentation\Controllers\MetricsController;

return static function (RouterInterface $router): void {
    $router->get('/health', [HealthController::class, 'health'], name: 'health');
    $router->get('/ready', [HealthController::class, 'ready'], name: 'ready');
    $router->get('/metrics', [MetricsController::class, 'index'], name: 'metrics');
};

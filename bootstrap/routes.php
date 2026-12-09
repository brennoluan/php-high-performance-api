<?php

declare(strict_types=1);

use App\Core\Contracts\RouterInterface;
use App\Core\Routing\Router;

return static function (RouterInterface $router): void {
    $basePath = dirname(__DIR__);

    /** @var callable(RouterInterface): void $registerHealth */
    $registerHealth = require $basePath . '/routes/health.php';
    $registerHealth($router);

    /** @var callable(RouterInterface): void $registerApi */
    $registerApi = require $basePath . '/routes/api.php';
    $registerApi($router);

    if ($router instanceof Router) {
        $router->compile();
    }
};

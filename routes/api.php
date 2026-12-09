<?php

declare(strict_types=1);

use App\Core\Contracts\RouterInterface;
use App\Presentation\Controllers\AuthController;
use App\Presentation\Controllers\BenchmarkController;
use App\Presentation\Controllers\DashboardController;
use App\Presentation\Controllers\ProductController;
use App\Presentation\Controllers\UserController;
use App\Presentation\Middleware\AuthenticationMiddleware;
use App\Presentation\Middleware\AuthorizationMiddleware;
use App\Presentation\Middleware\RateLimitMiddleware;

return static function (RouterInterface $router): void {
    $router->group('/api/v1', static function (RouterInterface $v1): void {
        // Authentication
        $v1->post('/auth/login', [AuthController::class, 'login'], name: 'auth.login');
        $v1->get(
            '/auth/me',
            [AuthController::class, 'me'],
            [AuthenticationMiddleware::class],
            name: 'auth.me',
        );

        // Users CRUD
        $v1->get('/users', [UserController::class, 'index'], name: 'users.index');
        $v1->get('/users/{id:\d+}', [UserController::class, 'show'], name: 'users.show');
        $v1->post('/users', [UserController::class, 'store'], name: 'users.store');
        $v1->put('/users/{id:\d+}', [UserController::class, 'update'], name: 'users.update');
        $v1->delete('/users/{id:\d+}', [UserController::class, 'destroy'], name: 'users.destroy');

        // Admin-protected endpoint demonstrating RBAC AuthorizationMiddleware
        $v1->get(
            '/admin/summary',
            [DashboardController::class, 'index'],
            [AuthenticationMiddleware::class, AuthorizationMiddleware::class],
            name: 'admin.summary',
        );

        // Products (with Redis cache-aside reads)
        $v1->get('/products', [ProductController::class, 'index'], name: 'products.index');
        $v1->get('/products/{id:\d+}', [ProductController::class, 'show'], name: 'products.show');
        $v1->post('/products', [ProductController::class, 'store'], name: 'products.store');

        // Dashboards (sequential vs coroutine concurrent I/O)
        $v1->get('/dashboard', [DashboardController::class, 'index'], name: 'dashboard.index');
        $v1->get('/dashboard/concurrent', [DashboardController::class, 'concurrent'], name: 'dashboard.concurrent');

        // Deterministic JSON serialization benchmark
        $v1->get('/benchmark/json', [BenchmarkController::class, 'json'], name: 'benchmark.json');
    }, [RateLimitMiddleware::class]);
};

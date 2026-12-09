<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Application\Application;
use App\Core\Http\Request;
use App\Core\Http\RequestFactory;
use App\Core\Http\Response;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MiddlewarePipelineTest extends TestCase
{
    public function testBootstrappedApplicationHandlesHealthAndMetricsAnd404(): void
    {
        /** @var callable(): Application $bootstrap */
        $bootstrap = require dirname(__DIR__, 3) . '/bootstrap/app.php';
        $app = $bootstrap();

        $healthResponse = $app->handle(RequestFactory::fromRaw('GET', '/health'));
        self::assertSame(200, $healthResponse->status->value);
        self::assertNotNull($healthResponse->header('X-Request-ID'));
        self::assertSame('nosniff', $healthResponse->header('X-Content-Type-Options'));

        $notFoundResponse = $app->handle(RequestFactory::fromRaw('GET', '/does-not-exist'));
        self::assertSame(404, $notFoundResponse->status->value);
        self::assertStringContainsString('"code":"not_found"', $notFoundResponse->body);

        $metricsResponse = $app->handle(RequestFactory::fromRaw('GET', '/metrics'));
        self::assertSame(200, $metricsResponse->status->value);
        self::assertStringContainsString('http_requests_total{method="GET",route="/health",status="200"} 1', $metricsResponse->body);
        self::assertStringContainsString('http_requests_total{method="GET",route="__unmatched__",status="404"} 1', $metricsResponse->body);
    }

    public function testUnhandledExceptionIsHiddenWhenDebugIsFalse(): void
    {
        /** @var callable(): Application $bootstrap */
        $bootstrap = require dirname(__DIR__, 3) . '/bootstrap/app.php';
        $config = new \App\Core\Support\Config([
            'app' => ['name' => 'test', 'env' => 'testing', 'debug' => false, 'version' => '1.0.0'],
            'logging' => ['level' => 'error', 'log_requests' => false, 'stream' => 'php://stdout'],
            'metrics' => ['enabled' => true],
            'security' => ['cors' => ['allowed_origins' => ['*']]],
        ]);

        /** @var callable(?\App\Core\Support\Config): Application $bootstrapWithConfig */
        $bootstrapWithConfig = require dirname(__DIR__, 3) . '/bootstrap/app.php';
        $app = $bootstrapWithConfig($config);

        $app->router()->get('/boom', static function (Request $r): Response {
            throw new RuntimeException('Sensitive database secret leaked');
        });

        $response = $app->handle(RequestFactory::fromRaw('GET', '/boom'));
        self::assertSame(500, $response->status->value);
        self::assertStringNotContainsString('Sensitive database secret leaked', $response->body);
        self::assertStringContainsString('Internal server error', $response->body);
    }
}

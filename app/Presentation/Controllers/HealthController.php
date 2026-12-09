<?php

declare(strict_types=1);

namespace App\Presentation\Controllers;

use App\Core\Contracts\CacheInterface;
use App\Core\Http\HttpStatus;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ResponseFactory;
use App\Core\Support\Config;
use App\Infrastructure\Database\DatabaseManager;

final readonly class HealthController
{
    public function __construct(
        private ResponseFactory $responseFactory,
        private Config $config,
        private DatabaseManager $db,
        private CacheInterface $cache,
    ) {
    }

    public function health(Request $request): Response
    {
        return $this->responseFactory->json([
            'status' => 'ok',
            'service' => $this->config->string('app.name', 'php-high-performance-api'),
            'version' => $this->config->string('app.version', '1.0.0'),
            'php_version' => PHP_VERSION,
            'runtime' => extension_loaded('openswoole') && PHP_SAPI === 'cli' ? 'openswoole' : PHP_SAPI,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ], HttpStatus::OK);
    }

    public function ready(Request $request): Response
    {
        $mysqlOk = $this->db->ping();
        $redisOk = $this->cache->ping();
        $allHealthy = $mysqlOk && $redisOk;

        return $this->responseFactory->json([
            'status' => $allHealthy ? 'ready' : 'degraded',
            'checks' => [
                'mysql' => $mysqlOk ? 'ok' : 'error',
                'redis' => $redisOk ? 'ok' : 'error',
            ],
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ], $allHealthy ? HttpStatus::OK : HttpStatus::SERVICE_UNAVAILABLE);
    }
}

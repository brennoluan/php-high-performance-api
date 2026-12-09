<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Application\Application;
use App\Core\Contracts\ConnectionPoolInterface;
use App\Core\Contracts\MetricsRegistryInterface;
use App\Core\Support\Config;
use App\Runtime\Metrics\MetricsStorageInterface;
use OpenSwoole\Coroutine;
use OpenSwoole\Http\Request as SwooleRequest;
use OpenSwoole\Http\Response as SwooleResponse;
use OpenSwoole\Http\Server as SwooleHttpServer;
use OpenSwoole\Timer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Manages the OpenSwoole worker process lifecycle:
 * - Boots an isolated DI container and connection pools inside each worker (never forked across workers).
 * - Publishes periodic worker memory, coroutine, and pool metrics into shared memory.
 * - Handles each HTTP request with request-scoped objects and full exception isolation.
 * - Gracefully closes pools and clears timers on worker stop/exit.
 */
final class WorkerLifecycle
{
    private ?Application $app = null;

    private ?int $metricsTimerId = null;

    private int $workerId = -1;

    /**
     * @param callable(?Config, ?MetricsStorageInterface): Application $appFactory
     * @param list<class-string<ConnectionPoolInterface<object>>> $poolServiceIds
     */
    public function __construct(
        private readonly Config $config,
        private readonly MetricsStorageInterface $metricsStorage,
        private readonly LoggerInterface $logger,
        private readonly mixed $appFactory,
        private readonly array $poolServiceIds = [],
    ) {
    }

    public function onStart(SwooleHttpServer $server): void
    {
        $this->logger->info('openswoole_server_started', [
            'master_pid' => $server->master_pid,
            'manager_pid' => $server->manager_pid,
            'host' => $this->config->string('swoole.host', '0.0.0.0'),
            'port' => $this->config->int('swoole.port', 9501),
            'workers' => $this->config->int('swoole.worker_num', 4),
            'php_version' => PHP_VERSION,
        ]);
    }

    public function onWorkerStart(SwooleHttpServer $server, int $workerId): void
    {
        $this->workerId = $workerId;
        ini_set('memory_limit', $this->config->string('swoole.memory_limit', '256M'));

        RuntimeHooks::enable($this->config);

        /** @var callable(?Config, ?MetricsStorageInterface): Application $factory */
        $factory = $this->appFactory;
        $this->app = $factory($this->config, $this->metricsStorage);

        $metrics = $this->app->container()->make(MetricsRegistryInterface::class);
        $metrics->setGauge('swoole_workers', (float) $this->config->int('swoole.worker_num', 4));
        $metrics->setGauge('swoole_coroutines_max', (float) $this->config->int('swoole.max_coroutine', 3000));

        $this->publishWorkerMetrics($metrics);

        $timerId = Timer::tick(2000, function () use ($metrics): void {
            $this->publishWorkerMetrics($metrics);
        });
        $this->metricsTimerId = is_int($timerId) ? $timerId : null;

        $this->logger->info('openswoole_worker_started', [
            'worker_id' => $workerId,
            'worker_pid' => $server->worker_pid,
        ]);
    }

    public function onRequest(SwooleRequest $swooleRequest, SwooleResponse $swooleResponse): void
    {
        if ($this->app === null) {
            $swooleResponse->status(503);
            $swooleResponse->header('Content-Type', 'application/json; charset=utf-8');
            $swooleResponse->end('{"error":{"code":"service_unavailable","message":"Worker not initialized"}}');

            return;
        }

        try {
            $request = SwooleRequestBridge::toRequest($swooleRequest);
            $response = $this->app->handle($request);
            SwooleRequestBridge::emit($response, $swooleResponse);
        } catch (Throwable $e) {
            $this->logger->critical('openswoole_unhandled_request_failure', [
                'worker_id' => $this->workerId,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $swooleResponse->status(500);
            $swooleResponse->header('Content-Type', 'application/json; charset=utf-8');
            $swooleResponse->end('{"error":{"code":"internal_server_error","message":"Internal server error"}}');
        }
    }

    public function onWorkerStop(SwooleHttpServer $server, int $workerId): void
    {
        $this->cleanupWorkerResources($workerId);
    }

    public function onWorkerExit(SwooleHttpServer $server, int $workerId): void
    {
        $this->cleanupWorkerResources($workerId);
    }

    public function onWorkerError(SwooleHttpServer $server, int $workerId, int $workerPid, int $exitCode, int $signal): void
    {
        $this->logger->error('openswoole_worker_error', [
            'worker_id' => $workerId,
            'worker_pid' => $workerPid,
            'exit_code' => $exitCode,
            'signal' => $signal,
        ]);
    }

    public function onShutdown(SwooleHttpServer $server): void
    {
        $this->logger->info('openswoole_server_shutdown', [
            'master_pid' => $server->master_pid,
        ]);
    }

    private function publishWorkerMetrics(MetricsRegistryInterface $metrics): void
    {
        $workerLabel = ['worker' => (string) $this->workerId];
        $metrics->setGauge('php_memory_usage_bytes', (float) memory_get_usage(true), $workerLabel);
        $metrics->setGauge('php_memory_peak_bytes', (float) memory_get_peak_usage(true), $workerLabel);

        /** @var array<string, mixed> $coStats */
        $coStats = Coroutine::stats();
        if (isset($coStats['coroutine_num']) && is_numeric($coStats['coroutine_num'])) {
            $metrics->setGauge('swoole_coroutines_active', (float) $coStats['coroutine_num']);
        }
        if (isset($coStats['coroutine_peak_num']) && is_numeric($coStats['coroutine_peak_num'])) {
            $metrics->setGauge('swoole_coroutines_max', (float) $coStats['coroutine_peak_num']);
        }

        if ($this->app === null) {
            return;
        }

        $container = $this->app->container();
        foreach ($this->poolServiceIds as $poolId) {
            if (!$container->has($poolId)) {
                continue;
            }

            $pool = $container->get($poolId);
            if (!$pool instanceof ConnectionPoolInterface) {
                continue;
            }

            if (str_contains($poolId, 'Redis')) {
                $metrics->setGauge('redis_connections_active', (float) $pool->activeCount(), $workerLabel);
            } else {
                $metrics->setGauge('database_connections_active', (float) $pool->activeCount(), $workerLabel);
                $metrics->setGauge('database_connections_idle', (float) $pool->idleCount(), $workerLabel);
            }
        }
    }

    private function cleanupWorkerResources(int $workerId): void
    {
        if ($this->metricsTimerId !== null) {
            Timer::clear($this->metricsTimerId);
            $this->metricsTimerId = null;
        }

        if ($this->app !== null) {
            $container = $this->app->container();
            foreach ($this->poolServiceIds as $poolId) {
                if (!$container->has($poolId)) {
                    continue;
                }
                $pool = $container->get($poolId);
                if ($pool instanceof ConnectionPoolInterface) {
                    $pool->close();
                }
            }
        }

        $this->logger->info('openswoole_worker_stopped', [
            'worker_id' => $workerId,
        ]);
    }
}

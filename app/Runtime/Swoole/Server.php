<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Application\Application;
use App\Core\Contracts\ConnectionPoolInterface;
use App\Core\Support\Config;
use App\Runtime\Metrics\MetricsStorageInterface;
use App\Runtime\Metrics\SwooleTableMetricsStorage;
use Psr\Log\LoggerInterface;

final readonly class Server
{
    /**
     * @param callable(?Config, ?MetricsStorageInterface): Application $appFactory
     * @param list<class-string<ConnectionPoolInterface<object>>> $poolServiceIds
     */
    public function __construct(
        private Config $config,
        private LoggerInterface $logger,
        private mixed $appFactory,
        private array $poolServiceIds = [],
    ) {
    }

    public function start(): void
    {
        // Shared-memory metrics table MUST be allocated before Server::start()
        // so all forked worker processes share the same memory segment.
        $metricsStorage = new SwooleTableMetricsStorage(8192);

        $httpServer = ServerFactory::create($this->config);

        $lifecycle = new WorkerLifecycle(
            config: $this->config,
            metricsStorage: $metricsStorage,
            logger: $this->logger,
            appFactory: $this->appFactory,
            poolServiceIds: $this->poolServiceIds,
        );

        $httpServer->on('start', [$lifecycle, 'onStart']);
        $httpServer->on('workerStart', [$lifecycle, 'onWorkerStart']);
        $httpServer->on('request', [$lifecycle, 'onRequest']);
        $httpServer->on('workerStop', [$lifecycle, 'onWorkerStop']);
        $httpServer->on('workerExit', [$lifecycle, 'onWorkerExit']);
        $httpServer->on('workerError', [$lifecycle, 'onWorkerError']);
        $httpServer->on('shutdown', [$lifecycle, 'onShutdown']);

        $httpServer->start();
    }
}

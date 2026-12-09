<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Support\Config;
use OpenSwoole\Constant;
use OpenSwoole\Http\Server as SwooleHttpServer;

final readonly class ServerFactory
{
    public static function create(Config $config): SwooleHttpServer
    {
        $host = $config->string('swoole.host', '0.0.0.0');
        $port = $config->int('swoole.port', 9501);

        $server = new SwooleHttpServer($host, $port, SwooleHttpServer::SIMPLE_MODE, Constant::SOCK_TCP);

        $server->set([
            'worker_num' => max(1, $config->int('swoole.worker_num', 4)),
            'max_request' => max(0, $config->int('swoole.max_request', 10000)),
            'max_coroutine' => max(100, $config->int('swoole.max_coroutine', 3000)),
            'enable_coroutine' => true,
            'reload_async' => true,
            'max_wait_time' => max(1, $config->int('swoole.max_wait_time', 10)),
            'package_max_length' => $config->int('swoole.package_max_length', 2 * 1024 * 1024),
            'buffer_output_size' => 4 * 1024 * 1024,
            'open_tcp_nodelay' => true,
            'http_compression' => false, // Compression handled by Nginx reverse proxy
            'log_level' => Constant::LOG_WARNING,
        ]);

        return $server;
    }
}

#!/usr/bin/env php
<?php

declare(strict_types=1);

use OpenSwoole\Coroutine;
use OpenSwoole\Http\Request;
use OpenSwoole\Http\Response;
use OpenSwoole\Http\Server;

$server = new Server('0.0.0.0', 8082, Server::SIMPLE_MODE);
$server->set([
    'worker_num' => 2,
    'enable_coroutine' => true,
    'max_coroutine' => 3000,
]);

$server->on('request', static function (Request $request, Response $response): void {
    $uri = (string) ($request->server['request_uri'] ?? '/');
    if ($uri === '/health') {
        $response->header('Content-Type', 'application/json');
        $response->end('{"status":"ok","service":"mock-upstream"}');

        return;
    }

    $delayMs = isset($request->get['delay_ms']) && is_numeric($request->get['delay_ms'])
        ? max(0, min(500, (int) $request->get['delay_ms']))
        : 20;

    if ($delayMs > 0) {
        Coroutine::usleep($delayMs * 1000);
    }

    $response->header('Content-Type', 'application/json');
    $response->end(json_encode([
        'source' => 'deterministic-mock-upstream',
        'delay_ms' => $delayMs,
        'currency' => 'USD',
        'fx_rates' => [
            'EUR' => 0.92,
            'GBP' => 0.79,
            'BRL' => 5.15,
        ],
        'inventory_status' => 'healthy',
        'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ], JSON_THROW_ON_ERROR));
});

$server->start();

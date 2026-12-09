<?php

declare(strict_types=1);

use App\Core\Support\Env;

return [
    'enabled' => Env::bool('METRICS_ENABLED', true),
    'namespace' => Env::string('METRICS_NAMESPACE', 'app'),
    'http_buckets' => [0.001, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0],
    'db_buckets' => [0.0005, 0.001, 0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0],
];

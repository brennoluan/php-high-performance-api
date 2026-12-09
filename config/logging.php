<?php

declare(strict_types=1);

use App\Core\Support\Env;

return [
    'level' => Env::string('LOG_LEVEL', 'info'),
    'log_requests' => Env::bool('LOG_REQUESTS', true),
    'stream' => Env::string('LOG_STREAM', 'php://stdout'),
];

<?php

declare(strict_types=1);

use App\Core\Support\Env;

$originsRaw = Env::string('CORS_ALLOWED_ORIGINS', '*');
$origins = array_values(array_filter(array_map('trim', explode(',', $originsRaw)), static fn (string $v): bool => $v !== ''));

return [
    'jwt' => [
        'secret' => Env::string('JWT_SECRET', ''),
        'issuer' => Env::string('JWT_ISSUER', 'php-high-performance-api'),
        'ttl' => Env::int('JWT_TTL_SECONDS', 3600),
    ],
    'rate_limit' => [
        'enabled' => Env::bool('RATE_LIMIT_ENABLED', true),
        'max_requests' => Env::int('RATE_LIMIT_MAX_REQUESTS', 120),
        'window_seconds' => Env::int('RATE_LIMIT_WINDOW_SECONDS', 60),
    ],
    'cors' => [
        'allowed_origins' => $origins !== [] ? $origins : ['*'],
    ],
];

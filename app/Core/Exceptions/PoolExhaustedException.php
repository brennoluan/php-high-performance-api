<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class PoolExhaustedException extends HttpException
{
    public function __construct(string $poolName, float $timeoutSeconds)
    {
        parent::__construct(
            HttpStatus::SERVICE_UNAVAILABLE,
            sprintf('Connection pool "%s" exhausted after %.2fs', $poolName, $timeoutSeconds),
            'pool_exhausted',
            ['pool' => $poolName],
            ['Retry-After' => '1'],
        );
    }
}

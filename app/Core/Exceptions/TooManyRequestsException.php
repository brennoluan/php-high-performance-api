<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class TooManyRequestsException extends HttpException
{
    public function __construct(int $retryAfterSeconds = 60, string $message = 'Rate limit exceeded')
    {
        parent::__construct(
            HttpStatus::TOO_MANY_REQUESTS,
            $message,
            'rate_limit_exceeded',
            ['retry_after' => $retryAfterSeconds],
            ['Retry-After' => (string) $retryAfterSeconds],
        );
    }
}

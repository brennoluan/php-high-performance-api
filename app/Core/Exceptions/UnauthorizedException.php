<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class UnauthorizedException extends HttpException
{
    public function __construct(string $message = 'Authentication required')
    {
        parent::__construct(
            HttpStatus::UNAUTHORIZED,
            $message,
            'unauthorized',
            headers: ['WWW-Authenticate' => 'Bearer'],
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class ForbiddenException extends HttpException
{
    public function __construct(string $message = 'Access denied')
    {
        parent::__construct(HttpStatus::FORBIDDEN, $message, 'forbidden');
    }
}

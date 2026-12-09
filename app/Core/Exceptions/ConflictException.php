<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class ConflictException extends HttpException
{
    public function __construct(string $message = 'Resource conflict')
    {
        parent::__construct(HttpStatus::CONFLICT, $message, 'conflict');
    }
}

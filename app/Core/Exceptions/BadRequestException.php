<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class BadRequestException extends HttpException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(string $message = 'Bad request', array $details = [])
    {
        parent::__construct(HttpStatus::BAD_REQUEST, $message, 'bad_request', $details);
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class ValidationException extends HttpException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(array $errors, string $message = 'Validation failed')
    {
        parent::__construct(
            HttpStatus::UNPROCESSABLE_ENTITY,
            $message,
            'validation_error',
            ['fields' => $errors],
        );
    }
}

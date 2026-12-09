<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;
use RuntimeException;
use Throwable;

class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly HttpStatus $status,
        string $message = '',
        public readonly string $errorCode = 'http_error',
        public readonly array $details = [],
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $status->reasonPhrase(), $status->value, $previous);
    }
}

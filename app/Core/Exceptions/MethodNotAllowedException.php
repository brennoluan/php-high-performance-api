<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use App\Core\Http\HttpStatus;

final class MethodNotAllowedException extends HttpException
{
    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(array $allowedMethods)
    {
        $allow = implode(', ', $allowedMethods);
        parent::__construct(
            HttpStatus::METHOD_NOT_ALLOWED,
            sprintf('Method not allowed. Allowed methods: %s', $allow),
            'method_not_allowed',
            ['allowed_methods' => $allowedMethods],
            ['Allow' => $allow],
        );
    }
}

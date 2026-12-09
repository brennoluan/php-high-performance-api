<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Serialization\JsonSerializer;

final class JsonResponse extends Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        mixed $data,
        HttpStatus $status = HttpStatus::OK,
        array $headers = [],
    ) {
        $body = (new JsonSerializer())->encode($data);
        $defaultHeaders = [
            'Content-Type' => 'application/json; charset=utf-8',
        ];

        parent::__construct($body, $status, array_merge($defaultHeaders, $headers));
    }
}

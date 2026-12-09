<?php

declare(strict_types=1);

namespace App\Core\Http;

final readonly class ResponseFactory
{
    /**
     * @param array<string, string> $headers
     */
    public function json(mixed $data, HttpStatus $status = HttpStatus::OK, array $headers = []): JsonResponse
    {
        return new JsonResponse($data, $status, $headers);
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function ok(mixed $data, array $meta = []): JsonResponse
    {
        $payload = ['data' => $data];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return new JsonResponse($payload, HttpStatus::OK);
    }

    public function created(mixed $data): JsonResponse
    {
        return new JsonResponse(['data' => $data], HttpStatus::CREATED);
    }

    public function noContent(): Response
    {
        return new Response('', HttpStatus::NO_CONTENT);
    }

    /**
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     */
    public function error(
        HttpStatus $status,
        string $code,
        string $message,
        string $requestId = '',
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($details !== []) {
            $error['details'] = $details;
        }

        $payload = [
            'error' => $error,
            'request_id' => $requestId,
        ];

        return new JsonResponse($payload, $status, $headers);
    }

    public function text(string $body, HttpStatus $status = HttpStatus::OK, string $contentType = 'text/plain; charset=utf-8'): Response
    {
        return new Response($body, $status, ['Content-Type' => $contentType]);
    }
}

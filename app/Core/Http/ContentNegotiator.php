<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Exceptions\HttpException;

final readonly class ContentNegotiator
{
    /**
     * Ensures the client accepts JSON (or wildcard) on JSON API endpoints.
     */
    public function assertAcceptsJson(Request $request): void
    {
        $accept = $request->header('accept');
        if ($accept === null || $accept === '' || str_contains($accept, '*/*') || str_contains($accept, 'application/json')) {
            return;
        }

        throw new HttpException(
            HttpStatus::NOT_ACCEPTABLE,
            'Only application/json responses are supported.',
            'not_acceptable',
        );
    }

    public function assertJsonContentTypeIfHasBody(Request $request): void
    {
        if ($request->rawBody === '') {
            return;
        }

        $contentType = strtolower($request->header('content-type', '') ?? '');
        if ($contentType === '' || str_contains($contentType, 'application/json')) {
            return;
        }

        throw new HttpException(
            HttpStatus::UNSUPPORTED_MEDIA_TYPE,
            'Request Content-Type must be application/json.',
            'unsupported_media_type',
        );
    }
}

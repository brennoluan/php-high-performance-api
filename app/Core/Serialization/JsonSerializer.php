<?php

declare(strict_types=1);

namespace App\Core\Serialization;

use App\Core\Contracts\SerializerInterface;
use App\Core\Exceptions\BadRequestException;
use JsonException;

final readonly class JsonSerializer implements SerializerInterface
{
    private const int ENCODE_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function encode(mixed $data): string
    {
        return json_encode($data, self::ENCODE_FLAGS);
    }

    public function decodeObject(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new BadRequestException('Invalid JSON payload: ' . $e->getMessage());
        }

        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new BadRequestException('JSON payload must be a JSON object.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}

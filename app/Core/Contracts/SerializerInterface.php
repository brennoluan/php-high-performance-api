<?php

declare(strict_types=1);

namespace App\Core\Contracts;

interface SerializerInterface
{
    /**
     * @param mixed $data
     */
    public function encode(mixed $data): string;

    /**
     * @return array<string, mixed>
     */
    public function decodeObject(string $json): array;
}

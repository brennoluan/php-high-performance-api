<?php

declare(strict_types=1);

namespace App\Core\Http;

class Response
{
    /** @var array<string, string> */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $body = '',
        public readonly HttpStatus $status = HttpStatus::OK,
        array $headers = [],
    ) {
        $this->headers = $headers;
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = $this->headers;
        $headers[$name] = $value;

        return new self($this->body, $this->status, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return new self($this->body, $this->status, array_merge($this->headers, $headers));
    }

    public function withStatus(HttpStatus $status): self
    {
        return new self($this->body, $status, $this->headers);
    }

    public function header(string $name): ?string
    {
        $lower = strtolower($name);
        foreach ($this->headers as $k => $v) {
            if (strtolower($k) === $lower) {
                return $v;
            }
        }

        return null;
    }
}

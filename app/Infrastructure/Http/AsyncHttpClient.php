<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use JsonException;
use OpenSwoole\Coroutine;
use OpenSwoole\Coroutine\Http\Client as CoroutineHttpClient;
use RuntimeException;

/**
 * Non-blocking HTTP GET client using OpenSwoole\Coroutine\Http\Client inside coroutines
 * and PHP streams/cURL with strict timeouts in PHP-FPM.
 */
final readonly class AsyncHttpClient
{
    /**
     * @return array<string, mixed>
     */
    public function getJson(string $url, float $timeoutSeconds = 1.5): array
    {
        $parsed = parse_url($url);
        if (!is_array($parsed) || !isset($parsed['host'])) {
            throw new RuntimeException(sprintf('Invalid upstream URL: "%s".', $url));
        }

        $scheme = $parsed['scheme'] ?? 'http';
        $host = $parsed['host'];
        $ssl = $scheme === 'https';
        $port = $parsed['port'] ?? ($ssl ? 443 : 80);
        $path = ($parsed['path'] ?? '/') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');

        if (extension_loaded('openswoole') && Coroutine::getCid() > 0) {
            $body = $this->fetchWithSwoole($host, $port, $ssl, $path, $timeoutSeconds);
        } else {
            $body = $this->fetchWithStream($url, $timeoutSeconds);
        }

        try {
            $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Upstream returned invalid JSON: ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Upstream JSON response must be an object.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function fetchWithSwoole(string $host, int $port, bool $ssl, string $path, float $timeoutSeconds): string
    {
        $client = new CoroutineHttpClient($host, $port, $ssl);
        $client->set(['timeout' => $timeoutSeconds]);
        $client->setHeaders([
            'Host' => $host,
            'Accept' => 'application/json',
            'Connection' => 'close',
        ]);

        try {
            $client->get($path);
            $statusCode = $client->statusCode;
            if ($statusCode < 200 || $statusCode >= 300) {
                throw new RuntimeException(sprintf(
                    'Upstream HTTP request failed with status %d (errCode=%d).',
                    $statusCode,
                    $client->errCode,
                ));
            }

            return is_string($client->body) ? $client->body : '';
        } finally {
            $client->close();
        }
    }

    private function fetchWithStream(string $url, float $timeoutSeconds): string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeoutSeconds,
                'header' => "Accept: application/json\r\nConnection: close\r\n",
                'ignore_errors' => false,
            ],
        ]);

        $body = file_get_contents($url, false, $context);
        if ($body === false) {
            throw new RuntimeException(sprintf('Upstream HTTP request to "%s" failed or timed out.', $url));
        }

        return $body;
    }
}

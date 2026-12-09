<?php

declare(strict_types=1);

namespace Tests\Functional;

use PHPUnit\Framework\TestCase;

final class ApiEndpointsFunctionalTest extends TestCase
{
    private string $baseUrl;

    protected function setUp(): void
    {
        $envUrl = getenv('TEST_API_BASE_URL');
        $this->baseUrl = is_string($envUrl) && $envUrl !== '' ? rtrim($envUrl, '/') : 'http://nginx';

        $health = $this->request('GET', '/health');
        if ($health['status'] !== 200) {
            self::markTestSkipped(sprintf('Live API at %s is not reachable.', $this->baseUrl));
        }
    }

    public function testHealthReadyAndMetricsEndpoints(): void
    {
        $health = $this->request('GET', '/health');
        self::assertSame(200, $health['status']);
        self::assertSame('ok', $health['json']['status'] ?? null);
        self::assertNotEmpty($health['headers']['x-request-id'] ?? '');
        self::assertSame('nosniff', $health['headers']['x-content-type-options'] ?? '');

        $ready = $this->request('GET', '/ready');
        self::assertSame(200, $ready['status']);
        self::assertSame('ready', $ready['json']['status'] ?? null);

        $metrics = $this->request('GET', '/metrics');
        self::assertSame(200, $metrics['status']);
        self::assertStringContainsString('http_requests_total', $metrics['body']);
        self::assertStringContainsString('swoole_workers', $metrics['body']);
    }

    public function testUserCrudLifecycleAndValidationAndErrorHandling(): void
    {
        $email = sprintf('func_%s@example.com', bin2hex(random_bytes(6)));

        // Malformed JSON -> 400
        $badJson = $this->request('POST', '/api/v1/users', rawBody: '{invalid');
        self::assertSame(400, $badJson['status']);

        // Validation error -> 422
        $invalid = $this->request('POST', '/api/v1/users', json: ['name' => 'x', 'email' => 'bad', 'password' => '123']);
        self::assertSame(422, $invalid['status']);

        // Create -> 201
        $created = $this->request('POST', '/api/v1/users', json: [
            'name' => 'Functional User',
            'email' => $email,
            'password' => 'Password123!',
        ]);
        self::assertSame(201, $created['status']);
        /** @var array<string, mixed> $createdData */
        $createdData = is_array($created['json']['data'] ?? null) ? $created['json']['data'] : [];
        $userId = is_numeric($createdData['id'] ?? null) ? (int) $createdData['id'] : 0;
        self::assertGreaterThan(0, $userId);

        // Duplicate email -> 409
        $dup = $this->request('POST', '/api/v1/users', json: [
            'name' => 'Dup User',
            'email' => $email,
            'password' => 'Password123!',
        ]);
        self::assertSame(409, $dup['status']);

        // Read -> 200
        $show = $this->request('GET', '/api/v1/users/' . $userId);
        self::assertSame(200, $show['status']);
        self::assertSame($email, is_array($show['json']['data'] ?? null) ? ($show['json']['data']['email'] ?? null) : null);

        // Update -> 200
        $updated = $this->request('PUT', '/api/v1/users/' . $userId, json: ['name' => 'Updated Functional User']);
        self::assertSame(200, $updated['status']);
        self::assertSame('Updated Functional User', is_array($updated['json']['data'] ?? null) ? ($updated['json']['data']['name'] ?? null) : null);

        // Delete -> 204
        $deleted = $this->request('DELETE', '/api/v1/users/' . $userId);
        self::assertSame(204, $deleted['status']);

        // Confirm deleted -> 404
        $missing = $this->request('GET', '/api/v1/users/' . $userId);
        self::assertSame(404, $missing['status']);
    }

    public function testAuthenticationAuthorizationAndMethodNotAllowed(): void
    {
        // Unauthenticated -> 401
        $unauth = $this->request('GET', '/api/v1/auth/me');
        self::assertSame(401, $unauth['status']);

        // Login as normal user
        $userLogin = $this->request('POST', '/api/v1/auth/login', json: [
            'email' => 'user1@example.com',
            'password' => 'Password123!',
        ]);
        self::assertSame(200, $userLogin['status']);
        $userToken = is_array($userLogin['json']['data'] ?? null) && is_string($userLogin['json']['data']['access_token'] ?? null)
            ? $userLogin['json']['data']['access_token']
            : '';
        self::assertNotEmpty($userToken);

        // Access /auth/me -> 200
        $me = $this->request('GET', '/api/v1/auth/me', headers: ['Authorization' => 'Bearer ' . $userToken]);
        self::assertSame(200, $me['status']);

        // Regular user on admin route -> 403
        $forbidden = $this->request('GET', '/api/v1/admin/summary', headers: ['Authorization' => 'Bearer ' . $userToken]);
        self::assertSame(403, $forbidden['status']);

        // Admin user on admin route -> 200
        $adminLogin = $this->request('POST', '/api/v1/auth/login', json: [
            'email' => 'admin@example.com',
            'password' => 'Password123!',
        ]);
        self::assertSame(200, $adminLogin['status']);
        $adminToken = is_array($adminLogin['json']['data'] ?? null) && is_string($adminLogin['json']['data']['access_token'] ?? null)
            ? $adminLogin['json']['data']['access_token']
            : '';

        $allowed = $this->request('GET', '/api/v1/admin/summary', headers: ['Authorization' => 'Bearer ' . $adminToken]);
        self::assertSame(200, $allowed['status']);

        // 404 & 405
        self::assertSame(404, $this->request('GET', '/api/v1/unknown-route')['status']);
        $methodNotAllowed = $this->request('DELETE', '/health');
        self::assertSame(405, $methodNotAllowed['status']);
        self::assertStringContainsString('GET', $methodNotAllowed['headers']['allow'] ?? '');
    }

    public function testConcurrentDashboardAndBenchmarkJsonEndpoints(): void
    {
        $concurrent = $this->request('GET', '/api/v1/dashboard/concurrent');
        self::assertSame(200, $concurrent['status']);
        /** @var array<string, mixed> $data */
        $data = is_array($concurrent['json']['data'] ?? null) ? $concurrent['json']['data'] : [];
        self::assertSame('concurrent_coroutines', $data['mode'] ?? null);
        /** @var array<string, array{ok: bool}> $branches */
        $branches = is_array($data['branches'] ?? null) ? $data['branches'] : [];
        self::assertCount(7, $branches);
        foreach ($branches as $name => $branch) {
            self::assertTrue($branch['ok'], sprintf('Concurrent branch "%s" failed', $name));
        }

        $bench = $this->request('GET', '/api/v1/benchmark/json?count=25');
        self::assertSame(200, $bench['status']);
        self::assertSame(25, is_array($bench['json']['data'] ?? null) ? ($bench['json']['data']['count'] ?? null) : null);
    }

    /**
     * @param ?array<string, mixed> $json
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string, json: array<string, mixed>}
     */
    private function request(
        string $method,
        string $path,
        ?array $json = null,
        ?string $rawBody = null,
        array $headers = [],
    ): array {
        $body = $rawBody ?? ($json !== null ? json_encode($json, JSON_THROW_ON_ERROR) : '');
        $headerLines = ['Accept: application/json', 'Connection: close'];
        if ($body !== '') {
            $headerLines[] = 'Content-Type: application/json';
        }
        foreach ($headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 5.0,
            ],
        ]);

        $responseBody = @file_get_contents($this->baseUrl . $path, false, $context);
        $rawHeaders = http_get_last_response_headers() ?? [];

        $status = 0;
        $parsedHeaders = [];
        foreach ($rawHeaders as $i => $line) {
            if ($i === 0 && preg_match('#HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $parsedHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }

        $strBody = is_string($responseBody) ? $responseBody : '';
        $decoded = json_decode($strBody, true);
        /** @var array<string, mixed> $jsonArr */
        $jsonArr = is_array($decoded) ? $decoded : [];

        return [
            'status' => $status,
            'headers' => $parsedHeaders,
            'body' => $strBody,
            'json' => $jsonArr,
        ];
    }
}

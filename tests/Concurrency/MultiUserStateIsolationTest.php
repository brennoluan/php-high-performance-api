<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use OpenSwoole\Coroutine;
use OpenSwoole\Coroutine\Channel;
use OpenSwoole\Coroutine\Http\Client;
use PHPUnit\Framework\TestCase;

/**
 * Critical state-isolation proof:
 * Authenticates 10 distinct users and fires 100 simultaneous concurrent requests across
 * OpenSwoole workers, asserting zero cross-request user, token, or request-ID leakage,
 * and proves exceptions in sibling requests never contaminate healthy concurrent requests.
 */
final class MultiUserStateIsolationTest extends TestCase
{
    private string $host;

    private int $port;

    protected function setUp(): void
    {
        if (!extension_loaded('openswoole')) {
            self::markTestSkipped('ext-openswoole is required for coroutine concurrency tests.');
        }

        $envHost = getenv('TEST_API_HOST');
        $this->host = is_string($envHost) && $envHost !== '' ? $envHost : 'nginx';
        $envPort = getenv('TEST_API_PORT');
        $this->port = is_string($envPort) && is_numeric($envPort) ? (int) $envPort : 80;
    }

    public function testConcurrentAuthenticatedUsersNeverLeakStateBetweenRequests(): void
    {
        $failures = [];
        $verifiedResponses = 0;

        Coroutine::run(function () use (&$failures, &$verifiedResponses): void {
            // Step 1: Authenticate 10 distinct real users
            /** @var list<array{id: int, email: string, token: string}> $users */
            $users = [];
            for ($u = 1; $u <= 10; ++$u) {
                $email = sprintf('user%d@example.com', $u);
                $client = new Client($this->host, $this->port);
                $client->set(['timeout' => 5.0]);
                $client->setHeaders([
                    'Host' => $this->host,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ]);
                $client->post('/api/v1/auth/login', json_encode([
                    'email' => $email,
                    'password' => 'Password123!',
                ], JSON_THROW_ON_ERROR));

                $status = $client->statusCode;
                $body = is_string($client->body) ? $client->body : '';
                $client->close();

                if ($status !== 200) {
                    $failures[] = sprintf('Login failed for %s: HTTP %d (%s)', $email, $status, $body);

                    return;
                }

                $decoded = json_decode($body, true);
                if (
                    !is_array($decoded)
                    || !is_array($decoded['data'] ?? null)
                    || !is_string($decoded['data']['access_token'] ?? null)
                    || !is_array($decoded['data']['user'] ?? null)
                ) {
                    $failures[] = sprintf('Unexpected login payload for %s', $email);

                    return;
                }

                $users[] = [
                    'id' => is_numeric($decoded['data']['user']['id'] ?? null) ? (int) $decoded['data']['user']['id'] : 0,
                    'email' => $email,
                    'token' => $decoded['data']['access_token'],
                ];
            }

            // Step 2: Fire 100 simultaneous interleaved requests (10 per user) to /api/v1/auth/me
            $totalRequests = 100;
            $channel = new Channel($totalRequests);

            for ($i = 0; $i < $totalRequests; ++$i) {
                $user = $users[$i % count($users)];
                $expectedRequestId = sprintf('iso-u%d-req%03d', $user['id'], $i);

                Coroutine::create(function () use ($user, $expectedRequestId, $channel, &$failures, &$verifiedResponses): void {
                    $client = new Client($this->host, $this->port);
                    $client->set(['timeout' => 5.0]);
                    $client->setHeaders([
                        'Host' => $this->host,
                        'Accept' => 'application/json',
                        'Authorization' => 'Bearer ' . $user['token'],
                        'X-Request-ID' => $expectedRequestId,
                    ]);
                    $client->get('/api/v1/auth/me');

                    $status = $client->statusCode;
                    $body = is_string($client->body) ? $client->body : '';
                    $respHeaders = is_array($client->headers) ? $client->headers : [];
                    $client->close();

                    if ($status !== 200) {
                        $failures[] = sprintf('Request %s returned HTTP %d: %s', $expectedRequestId, $status, $body);
                        $channel->push(false);

                        return;
                    }

                    $decoded = json_decode($body, true);
                    $auth = is_array($decoded) && is_array($decoded['data'] ?? null) && is_array($decoded['data']['auth'] ?? null)
                        ? $decoded['data']['auth']
                        : [];

                    $actualId = is_numeric($auth['user_id'] ?? null) ? (int) $auth['user_id'] : -1;
                    $actualEmail = is_string($auth['email'] ?? null) ? $auth['email'] : '';
                    $actualReqId = is_array($decoded) && is_array($decoded['data'] ?? null) && is_string($decoded['data']['request_id'] ?? null)
                        ? $decoded['data']['request_id']
                        : '';
                    $headerReqId = is_string($respHeaders['x-request-id'] ?? null) ? $respHeaders['x-request-id'] : '';

                    if (
                        $actualId !== $user['id']
                        || $actualEmail !== $user['email']
                        || $actualReqId !== $expectedRequestId
                        || $headerReqId !== $expectedRequestId
                    ) {
                        $failures[] = sprintf(
                            'STATE LEAKAGE! Expected (%d, %s, %s), got (%d, %s, %s, hdr=%s)',
                            $user['id'],
                            $user['email'],
                            $expectedRequestId,
                            $actualId,
                            $actualEmail,
                            $actualReqId,
                            $headerReqId,
                        );
                    } else {
                        ++$verifiedResponses;
                    }

                    $channel->push(true);
                });
            }

            for ($i = 0; $i < $totalRequests; ++$i) {
                $channel->pop(10.0);
            }
        });

        self::assertSame([], $failures, implode("\n", $failures));
        self::assertSame(100, $verifiedResponses);
    }

    public function testExceptionIsolationUnderMixedConcurrentTraffic(): void
    {
        $failures = [];
        $okCount = 0;
        $errorCount = 0;

        Coroutine::run(function () use (&$failures, &$okCount, &$errorCount): void {
            $total = 30;
            $channel = new Channel($total);

            for ($i = 0; $i < $total; ++$i) {
                Coroutine::create(function () use ($i, $channel, &$failures, &$okCount, &$errorCount): void {
                    $client = new Client($this->host, $this->port);
                    $client->set(['timeout' => 5.0]);
                    $client->setHeaders([
                        'Host' => $this->host,
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ]);

                    if ($i % 3 === 0) {
                        // Valid cached product read
                        $client->get('/api/v1/products/1');
                        $status = $client->statusCode;
                        $client->close();
                        if ($status === 200) {
                            ++$okCount;
                        } else {
                            $failures[] = sprintf('Healthy request %d failed with HTTP %d', $i, $status);
                        }
                    } elseif ($i % 3 === 1) {
                        // Deliberate 400 malformed JSON error
                        $client->post('/api/v1/users', '{malformed');
                        $status = $client->statusCode;
                        $client->close();
                        if ($status === 400) {
                            ++$errorCount;
                        } else {
                            $failures[] = sprintf('Expected 400 for request %d, got %d', $i, $status);
                        }
                    } else {
                        // Deliberate 401 unauthorized error
                        $client->get('/api/v1/auth/me');
                        $status = $client->statusCode;
                        $client->close();
                        if ($status === 401) {
                            ++$errorCount;
                        } else {
                            $failures[] = sprintf('Expected 401 for request %d, got %d', $i, $status);
                        }
                    }

                    $channel->push(true);
                });
            }

            for ($i = 0; $i < $total; ++$i) {
                $channel->pop(10.0);
            }
        });

        self::assertSame([], $failures, implode("\n", $failures));
        self::assertSame(10, $okCount);
        self::assertSame(20, $errorCount);
    }
}

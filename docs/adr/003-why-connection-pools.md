# ADR 003 — Why Per-Worker Coroutine Connection Pools

## Status
Accepted

## Context
Inside a persistent coroutine worker, sharing a single `PDO` or `Redis` socket across concurrent coroutines causes interleaved protocol packets, corrupted result sets, and mixed transaction boundaries. Conversely, opening a brand-new TCP + MySQL auth handshake per request wastes milliseconds and exhausts `max_connections`.

## Decision
Implement coroutine-safe pools (`App\Runtime\Database\ConnectionPool` and `App\Runtime\Redis\RedisPool`) backed by `OpenSwoole\Coroutine\Channel`, instantiated strictly inside `onWorkerStart` (one isolated pool per worker process, never shared across forks).

## Guarantees
- Exclusive single-coroutine ownership enforced via `withConnection(callable)` with `try ... finally` release.
- Bounded acquisition wait (`Channel::pop($timeout)`) raising `PoolExhaustedException` (HTTP 503) instead of hanging indefinitely.
- Automatic `rollBack()` guard on `release()` if an exception leaves a connection inside an open transaction.
- Idle health checks (`SELECT 1` / `PING`) and `maxLifetimeSeconds` connection recycling.
- Non-Swoole `DirectPdoPool` / `DirectRedisPool` adapters implement the same interfaces for PHP-FPM and CLI tooling.

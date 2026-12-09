# Database & Redis Connection Pooling

## Pool Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Idle: Lazy create (up to maxSize)
    Idle --> HealthCheck: borrow() if idle >= maxIdleSeconds
    HealthCheck --> Active: SELECT 1 / PING OK
    HealthCheck --> Discarded: Ping failed or expired
    Discarded --> Active: Transparently recreate
    Idle --> Active: Fast-path Channel::pop()
    Active --> RollbackGuard: release() in finally
    RollbackGuard --> Idle: Healthy & age < maxLifetime -> Channel::push()
    RollbackGuard --> Discarded: Broken / expired / pool closed
```

## Key Protections (`app/Runtime/Database/ConnectionPool.php`)

- **Per-worker isolation**: 4 workers × `DB_POOL_SIZE=16` = max 64 MySQL connections (well within `mysql` `max_connections=500`).
- **Bounded wait timeout**: When all 16 connections in a worker are busy, the 17th coroutine suspends on `Channel::pop($acquireTimeoutSeconds)` (default `3.0s`). If no connection frees in time, `PoolExhaustedException` returns HTTP `503 Service Unavailable` with `Retry-After: 1` instead of wedging workers.
- **Dirty transaction guard**: On every `release()`, if `$pdo->inTransaction()` is still true (e.g., after an unhandled exception), the pool executes `$pdo->rollBack()` automatically before returning the socket to the idle channel.
- **Broken socket eviction**: MySQL server-gone-away errors (`2006`, `2013`, `2055`) flag the connection `$broken = true` so it is discarded instead of poisoning the next coroutine.
- **Observability**: Every borrow records `database_pool_wait_seconds`; every query records `database_query_duration_seconds{operation}` and logs queries exceeding `DB_SLOW_QUERY_MS`.

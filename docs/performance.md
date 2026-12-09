# Performance Engineering Notes

## Why This Microframework Is Fast

1. **Zero per-request bootstrap**: In OpenSwoole, `onWorkerStart` loads config, constructs the DI container, caches constructor reflection metadata (`ReflectionCache`), compiles FastRoute's regex table, and initializes per-worker connection pools **once** per worker lifetime.
2. **OPcache + Tracing JIT (`docker/php/opcache.ini`)**: `opcache.enable_cli=1`, `opcache.validate_timestamps=0`, `opcache.jit=tracing`, `opcache.jit_buffer_size=64M` are enabled identically across OpenSwoole and PHP-FPM.
3. **Zero reflection on request hot path**: `ReflectionCache` stores constructor parameter definitions on first resolution; controllers and actions are resolved as immutable singletons.
4. **Native JSON serialization**: `JsonResponse` encodes arrays directly with `JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` without reflection-based hydration frameworks.
5. **Coroutine I/O fan-out**: `/api/v1/dashboard/concurrent` executes 7 independent I/O branches (4 MySQL queries, 1 Redis increment, 2×20ms HTTP upstream calls) in parallel child coroutines, reducing single-request wall-clock time from ~46–53ms (sequential) to ~21–25ms.
6. **Persistent HTTP/1.1 Keep-Alive upstream**: Nginx maintains up to 64 idle keep-alive sockets to OpenSwoole (`keepalive 64`, `Connection ""`), eliminating per-request TCP handshake overhead and `TIME_WAIT` port exhaustion.
7. **Lock-free-style shared-memory metrics**: `SwooleTableMetricsStorage` updates atomic 64-bit scaled integers in C shared memory in sub-microsecond time without Redis/HTTP round-trips.

## Where OpenSwoole Does NOT Magically Win

- **CPU-bound synchronous work (e.g., `password_hash` bcrypt cost 10 in Scenario D)**: OpenSwoole coroutines cooperatively yield only on I/O, not on synchronous C CPU loops. Under heavy bcrypt hashing, worker CPU saturates and throughput is governed by available vCPUs (though OpenSwoole still doubled PHP-FPM's RPS with 0% vs 1.56% error rate).
- **Downstream bottleneck saturation (Scenario G at 60–100 VUs)**: When 100 VUs each launch 4 concurrent MySQL queries + 2 HTTP calls against a single-host MySQL container and a 0.5-CPU mock upstream, OpenSwoole queues coroutines cleanly with 0% errors (increasing p95 latency gracefully), whereas PHP-FPM starts timing out once all 32 FPM children are occupied.

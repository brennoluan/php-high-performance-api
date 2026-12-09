# Concurrency Model & Coroutine Safety

## Coroutine Execution Model

OpenSwoole runs `worker_num` OS processes (default `4`), each executing an asynchronous epoll event loop. Every incoming HTTP request spawns an isolated coroutine (`max_coroutine = 3000`).

When `RuntimeHooks::enable()` calls `OpenSwoole\Runtime::enableCoroutine(true, Runtime::HOOK_ALL)`:
- Standard PHP `PDO` (mysqlnd), `phpredis`, sockets, DNS, and sleep calls are hooked at the C layer to suspend only the calling coroutine while waiting on I/O, letting the worker serve hundreds of other requests on the same CPU core.
- On PHP 8.5 + OpenSwoole 26.11+, setting `SWOOLE_USE_FIBER_CONTEXT=true` switches coroutine context switching to PHP's native `zend_fiber` backend for Xdebug/profiler compatibility.

## Coroutine Safety Rules Enforced in This Codebase

1. **No shared mutable request state**: `Request`, `Response`, and `AuthContext` are `final readonly` immutable objects passed by argument—never stored on container singletons or static variables.
2. **No cross-coroutine connection sharing**: Every MySQL (`PDO`) and Redis (`Redis`) connection is exclusively borrowed via `ConnectionPool::withConnection()` and released in a `finally` block.
3. **No pre-fork socket creation**: Pools are created strictly inside `onWorkerStart`, never before `$server->start()`.
4. **No blocking external HTTP calls**: `AsyncHttpClient` uses `OpenSwoole\Coroutine\Http\Client` with explicit timeouts inside coroutines.
5. **Bounded fan-out with timeouts**: `CoroutineManager::run()` caps total wait time with a strict deadline via `OpenSwoole\Coroutine\Channel::pop($remaining)` and captures child exceptions so one failing branch never crashes the request.
6. **Worker recycling**: `max_request = 10000` and `reload_async = true` recycle workers gracefully without dropping in-flight requests.

## Third-Party Compatibility Caution

Never assume arbitrary Composer libraries are coroutine-safe. Libraries that cache request state in `static` properties, hold persistent global PDO handles, or use blocking FFI/cURL without hooks can corrupt concurrent requests. This project avoids full-stack frameworks and verifies request isolation via `Tests\Concurrency\MultiUserStateIsolationTest`.

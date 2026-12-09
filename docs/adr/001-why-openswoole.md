# ADR 001 — Why OpenSwoole 26.11 on PHP 8.5

## Status
Accepted

## Context
Traditional PHP-FPM applications boot the PHP runtime, initialize dependency containers, compile route tables, and establish fresh TCP connections to MySQL and Redis on every HTTP request. Under concurrent I/O workloads (such as aggregating database queries, cache lookups, and upstream HTTP calls), PHP-FPM blocks one OS worker process per in-flight request.

## Decision
Adopt **OpenSwoole 26.11.1** on **PHP 8.5.13** (`openswoole/openswoole:26.11.1-php8.5`) as the primary production HTTP runtime while keeping the core HTTP kernel (`App\Core\Application\Application`) strictly decoupled via an adapter boundary (`App\Runtime\Swoole\*`).

## Consequences
- **Positive**: Persistent workers eliminate per-request bootstrap overhead; `Runtime::HOOK_ALL` and coroutines allow hundreds of concurrent I/O operations per worker; PHP 8.5 native `zend_fiber` coroutine context (`use_fiber_context`) enables optional Xdebug/profiler compatibility.
- **Negative / Trade-offs**: Engineers must enforce strict request isolation (no mutable singleton request state), manage explicit connection pools, and configure `max_request` worker recycling to guard against gradual memory growth.
- **Verification**: Measured benchmarks against an identical PHP 8.5 + PHP-FPM baseline confirmed 6.6×–15.7× higher throughput on HTTP, JSON, MySQL read, Redis cache, and concurrent I/O workloads, while CPU-bound bcrypt writes (`Scenario D`) remain compute-limited.

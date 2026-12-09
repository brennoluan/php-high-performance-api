# Architecture Overview

This project implements a Clean Architecture PHP 8.5 microframework optimized for long-lived OpenSwoole coroutine workers while remaining 100% runnable on standard PHP-FPM through adapter boundaries.

## Layer Separation

| Layer | Directory | Responsibility |
|---|---|---|
| **Core Framework** | `app/Core/` | HTTP abstractions, DI container with reflection caching, FastRoute wrapper, middleware pipeline, serialization, exceptions. **Zero OpenSwoole imports.** |
| **Runtime Adapters** | `app/Runtime/` | OpenSwoole HTTP server, worker lifecycle, coroutine runner, PDO/Redis pools (`Channel`-backed & direct FPM adapters), `OpenSwoole\Table` Prometheus storage. |
| **Domain** | `app/Domain/` | Pure Entities, Backed Enums, Value Objects (`Email`, `Money`, `Pagination`), and Repository Interfaces. |
| **Application** | `app/Application/` | Single-responsibility Actions, readonly DTOs, and strict request validators. |
| **Infrastructure** | `app/Infrastructure/` | PDO repositories, cache-aside decorators, Redis cache with stampede lock, atomic Lua rate limiter, HMAC-SHA256 JWT service, PSR-3 JSON logger, non-blocking HTTP client. |
| **Presentation** | `app/Presentation/` | Thin HTTP controllers and route middleware (`AuthenticationMiddleware`, `AuthorizationMiddleware`, `RateLimitMiddleware`). |

## HTTP Request Lifecycle

```mermaid
sequenceDiagram
    participant C as Client / k6
    participant N as Nginx 1.27
    participant S as OpenSwoole Worker
    participant K as Core Application Kernel
    participant M as Middleware Pipeline
    participant A as Action & Repositories
    participant D as MySQL / Redis Pool

    C->>N: HTTP/1.1 Request
    N->>S: Keep-Alive Proxy (X-Real-IP, X-Request-ID)
    S->>K: SwooleRequestBridge::toRequest()
    K->>K: FastRoute match (preserves bounded route template)
    K->>M: RequestId -> Metrics -> Logging -> Security -> CORS -> ExceptionHandler -> Route MW
    M->>A: Controller -> Action
    A->>D: pool->withConnection() (Coroutine yields on I/O)
    D-->>A: Result (connection released in finally)
    A-->>M: Immutable JsonResponse
    M-->>S: Final Response (+ headers, metrics recorded)
    S-->>N: HTTP Response
    N-->>C: JSON Payload
```

## Architectural Decision Records

See `docs/adr/` for full rationale behind OpenSwoole, Nginx, connection pooling, request-scoped isolation, FastRoute, and shared-memory metrics.

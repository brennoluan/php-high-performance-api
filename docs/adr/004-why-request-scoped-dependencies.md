# ADR 004 — Why Request-Scoped Immutable Objects & Stateless Singletons

## Status
Accepted

## Context
In long-lived OpenSwoole workers, singleton services survive across thousands of requests and execute concurrently across interleaved coroutines. Storing the current `Request`, authenticated user, or request ID on a singleton property or static variable causes catastrophic cross-user data leakage.

## Decision
1. Container singletons (`Application`, `Router`, repositories, actions, middleware) are immutable and hold zero per-request state.
2. `Request`, `Response`, and `AuthContext` are `final readonly` immutable value objects passed explicitly down the middleware pipeline (`Request::withAttribute()`).
3. Request-scoped identity (`X-Request-ID`, `AuthContext`) never enters the DI container.

## Verification
Proven continuously by `Tests\Concurrency\MultiUserStateIsolationTest`, which authenticates 10 distinct users and fires 100 simultaneous interleaved requests across OpenSwoole workers, asserting 0% user/token/request-ID cross-contamination.

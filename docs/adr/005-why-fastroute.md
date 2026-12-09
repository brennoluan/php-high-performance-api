# ADR 005 — Why FastRoute for HTTP Routing

## Status
Accepted

## Context
JSON APIs require fast static and parameterized route matching, strict HTTP method handling (`404 Not Found` vs `405 Method Not Allowed` with `Allow` header), route grouping, and route-level middleware without pulling in a full-stack framework.

## Decision
Wrap `nikic/fast-route:^1.4` behind `App\Core\Contracts\RouterInterface` (`App\Core\Routing\Router`). Routes are registered and compiled into FastRoute's combined regex dispatcher **once at worker boot** (`onWorkerStart`), eliminating per-request route compilation.

## Consequences
- **Positive**: Battle-tested O(1) static route lookup + optimized group-chunk regex matching for dynamic routes; preserves the matched route template (`/api/v1/users/{id}`) so Prometheus metrics never suffer high-cardinality raw-URL explosions.
- **Negative / Trade-offs**: Adds one lightweight zero-dependency Composer package (`nikic/fast-route`).

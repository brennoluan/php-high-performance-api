# PHP High-Performance API Framework (PHP 8.5 + OpenSwoole)

[![PHP 8.5](https://img.shields.io/badge/PHP-8.5.13-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![OpenSwoole 26.11](https://img.shields.io/badge/OpenSwoole-26.11.1-009688)](https://openswoole.com/)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-level%20max-brightgreen)](phpstan.neon)
[![PHPUnit 13](https://img.shields.io/badge/PHPUnit-13.5-36648B)](phpunit.xml)
[![Docker Compose](https://img.shields.io/badge/Docker-Compose%2012%20Services-2496ED?logo=docker&logoColor=white)](docker-compose.yml)
[![CI](https://github.com/brennoluan/php-high-performance-api/actions/workflows/ci.yml/badge.svg)](https://github.com/brennoluan/php-high-performance-api/actions/workflows/ci.yml)
[![Security](https://github.com/brennoluan/php-high-performance-api/actions/workflows/security.yml/badge.svg)](https://github.com/brennoluan/php-high-performance-api/actions/workflows/security.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

A production-oriented, zero-framework-bloat **PHP 8.5 JSON API microframework** powered by **OpenSwoole 26.11**, coroutine-safe **MySQL 8.4** and **Redis 7.4** connection pools, **Nginx 1.27** keep-alive reverse proxying, **Prometheus** shared-memory observability, **Grafana** auto-provisioned dashboards, comprehensive **concurrency/state-isolation tests**, and **reproducible k6/wrk head-to-head benchmarks** against an equivalent **PHP 8.5 + PHP-FPM** baseline.

Built without Laravel, Symfony Framework, or any full-stack framework—demonstrating PHP 8.5 internals, Clean Architecture, coroutine concurrency, observability engineering, and honest performance measurement.

---

## 1. Architecture Overview

### System Architecture

```mermaid
flowchart LR
    Client["HTTP Client / k6 / wrk"] --> Nginx["Nginx 1.27 Reverse Proxy\n:8080 (Keep-Alive / Rate Limit)"]
    Nginx -->|"HTTP/1.1 Keep-Alive"| Swoole["PHP 8.5 + OpenSwoole 26.11\n4 Persistent Workers + Coroutines"]
    Nginx -.->|"Bench Profile: FastCGI"| FPM["PHP 8.5 + PHP-FPM\n(32 Static Children Baseline)"]

    Swoole -->|"Channel PDO Pool\n(16/worker)"| MySQL["MySQL 8.4 LTS\n(Internal Only)"]
    Swoole -->|"Channel Redis Pool\n(16/worker)"| Redis["Redis 7.4\n(Internal Only)"]
    Swoole -->|"Coroutine HTTP"| Mock["Deterministic Mock Upstream\n(20ms I/O)"]

    FPM -.-> MySQL
    FPM -.-> Redis
    FPM -.-> Mock

    Swoole -->|"OpenSwoole\\Table\n/metrics (Internal)"| Prom["Prometheus v3.2\n:9090"]
    Nginx -->|":8081/stub_status"| NgxExp["Nginx Exporter"] --> Prom
    MySQL --> MySQLExp["MySQL Exporter"] --> Prom
    Redis --> RedisExp["Redis Exporter"] --> Prom
    NodeExp["Node Exporter"] --> Prom
    cAdv["cAdvisor"] --> Prom
    Prom --> Grafana["Grafana 11.5\n:3000 (3 Provisioned Dashboards)"]
```

### HTTP Request Lifecycle

```mermaid
sequenceDiagram
    participant C as Client
    participant N as Nginx 1.27
    participant W as OpenSwoole Worker
    participant K as Core Application Kernel
    participant P as Middleware Pipeline
    participant A as Action / Repository
    participant DB as MySQL / Redis Pool

    C->>N: HTTP Request
    N->>W: Keep-Alive Proxy (X-Real-IP, X-Request-ID)
    W->>K: SwooleRequestBridge::toRequest()
    K->>K: FastRoute Dispatch (Compiled once at WorkerStart)
    K->>P: RequestId -> Metrics -> Logging -> Security -> CORS -> ExceptionHandler -> Route MW
    P->>A: Thin Controller -> Action
    A->>DB: pool->withConnection() (Non-blocking coroutine yield)
    DB-->>A: Result (Released in finally)
    A-->>P: Immutable JsonResponse
    P-->>W: Response + Headers + Shared-Memory Metrics
    W-->>N: HTTP Response
    N-->>C: JSON Payload
```

### Coroutine Concurrent Execution (`/api/v1/dashboard/concurrent`)

```mermaid
flowchart TD
    Req["GET /api/v1/dashboard/concurrent"] --> CM["CoroutineManager::run(7 tasks, timeout=2.0s)"]
    CM --> C1["Coroutine 1: MySQL active users"]
    CM --> C2["Coroutine 2: MySQL active products"]
    CM --> C3["Coroutine 3: MySQL order summary"]
    CM --> C4["Coroutine 4: MySQL recent orders"]
    CM --> C5["Coroutine 5: Redis atomic counter"]
    CM --> C6["Coroutine 6: Async HTTP FX rates (20ms)"]
    CM --> C7["Coroutine 7: Async HTTP inventory (20ms)"]
    C1 & C2 & C3 & C4 & C5 & C6 & C7 --> Ch["OpenSwoole\\Coroutine\\Channel Collector"]
    Ch --> Resp["Aggregated JSON Response (~21.8ms wall-clock vs ~53ms sequential)"]
```

### Connection Pool Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Idle: Lazy Create (up to maxSize per worker)
    Idle --> Active: Channel::pop() (fast path)
    Idle --> HealthCheck: idle >= maxIdleSeconds
    HealthCheck --> Active: SELECT 1 / PING OK
    HealthCheck --> Discarded: Stale / Broken -> Recreate
    Active --> RollbackGuard: release() in finally
    RollbackGuard --> Idle: Healthy & age < maxLifetime -> Channel::push()
    RollbackGuard --> Discarded: Broken / Expired / Pool Closed
```

---

## 2. Technology Stack

| Layer | Technology | Pinned Version / Image |
|---|---|---|
| **Language** | PHP | `8.5.13` (`strict_types=1`, OPcache + Tracing JIT) |
| **Async Runtime** | OpenSwoole | `openswoole/openswoole:26.11.1-php8.5` (`openswoole/core:26.11.1`) |
| **Baseline Runtime** | PHP-FPM | `php:8.5-fpm` (static 32 children, identical extensions) |
| **Reverse Proxy** | Nginx | `nginx:1.27-alpine` |
| **Database** | MySQL LTS | `mysql:8.4` |
| **Cache & Rate Limit** | Redis | `redis:7.4-alpine` (`phpredis`) |
| **Routing** | FastRoute | `nikic/fast-route:1.4.0` |
| **Testing & Quality** | PHPUnit / PHPStan / CS-Fixer | `13.5.2` / `2.4.0` (level `max`) / `3.95.33` |
| **Load Testing** | k6 & wrk | `grafana/k6:latest` + `wrk` |
| **Observability** | Prometheus & Grafana | `prom/prometheus:v3.2.1` / `grafana/grafana:11.5.2` |
| **Exporters** | Node, cAdvisor, MySQL, Redis, Nginx | `v1.9.0`, `v0.51.0`, `v0.17.2`, `v1.67.0`, `1.4.1` |

---

## 3. Key Engineering Decisions

All major design choices are documented as ADRs in [`docs/adr/`](docs/adr/):

1. **[ADR 001 — OpenSwoole 26.11 on PHP 8.5](docs/adr/001-why-openswoole.md)**: Persistent workers + coroutine hooks with full runtime decoupling (`app/Core/` has zero OpenSwoole imports).
2. **[ADR 002 — Nginx Reverse Proxy](docs/adr/002-why-nginx-reverse-proxy.md)**: Persistent HTTP/1.1 upstream keep-alive (`keepalive 64`), perimeter rate limiting, TLS readiness, and restricted `/metrics`.
3. **[ADR 003 — Per-Worker Connection Pools](docs/adr/003-why-connection-pools.md)**: Exclusive single-coroutine ownership via `OpenSwoole\Coroutine\Channel`, bounded wait timeouts (`503 PoolExhaustedException`), automatic `rollBack()` guard on release, health checks, and connection recycling.
4. **[ADR 004 — Request-Scoped Isolation](docs/adr/004-why-request-scoped-dependencies.md)**: Immutable `Request`, `Response`, and `AuthContext` value objects — zero mutable per-request state on singletons, verified by 100-request concurrent multi-user tests.
5. **[ADR 005 — FastRoute](docs/adr/005-why-fastroute.md)**: Compiled once per worker boot; preserves normalized route templates (`/api/v1/users/{id}`) for bounded Prometheus labels.
6. **[ADR 006 — Shared-Memory Prometheus Metrics](docs/adr/006-why-shared-memory-metrics.md)**: `OpenSwoole\Table` allocated pre-fork in Master with `xxh128` row keys and scaled 64-bit atomic integer counters/histograms across all workers.

---

## 4. Feature List

- Custom PHP 8.5 microframework: autowiring PSR-11 DI container with `ReflectionCache` and circular dependency detection, immutable HTTP layer, FastRoute router (`404`/`405`), PSR-15-style middleware pipeline, strict native JSON serialization.
- Clean Architecture (`Core`, `Runtime`, `Domain`, `Application`, `Infrastructure`, `Presentation`) runnable on both OpenSwoole and PHP-FPM.
- Per-worker coroutine-safe MySQL (`PDO`) and Redis (`phpredis`) pools with timeout, ping health checks, transaction rollback guards, and pool wait/query duration histograms.
- Stampede-protected Redis cache-aside repositories (`SET NX PX` lock coalescing) + atomic Lua script rate limiter.
- Constant-time HMAC-SHA256 JWT authentication + RBAC authorization middleware.
- 12-service Docker Compose stack with 7 active Prometheus scrape targets, 6 alert rules, and 3 auto-provisioned Grafana dashboards.
- 5 automated PHPUnit test suites (Unit, Integration, Functional, Concurrency/State-Isolation, Performance) + PHPStan `level: max` (0 errors).
- Reproducible k6 & wrk benchmark suite with automated `matplotlib` chart and Markdown report generation.

---

## 5. Requirements & Quick Start

### Requirements
- Docker Engine `>= 24.0` + Docker Compose `v2+`
- `make` (optional)
- Python 3 + `matplotlib` + `numpy` (only for regenerating benchmark PNG charts)

### Installation & Docker Setup

```bash
git clone https://github.com/brennoluan/php-high-performance-api.git
cd php-high-performance-api

cp .env.example .env
make dev
```

Or using Docker Compose directly:

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec -T app php bin/console.php migrate
docker compose exec -T app php bin/console.php seed
```

### Exposed Development Ports

| Service | Host Port | Exposure |
|---|---|---|
| API (via Nginx) | `http://localhost:8080` | Exposed |
| Prometheus | `http://localhost:9090` | Exposed |
| Grafana | `http://localhost:3000` | Exposed |
| MySQL 8.4 | — | Internal `backend` network only |
| Redis 7.4 | — | Internal `backend` network only |

See [`docs/installation.md`](docs/installation.md), [`docs/docker.md`](docs/docker.md), and [`.env.example`](.env.example) for full configuration variables.

---

## 6. API Reference

| Method | Endpoint | Auth / Notes |
|---|---|---|
| `GET` | `/health` | Minimal liveness JSON (zero DB/Redis I/O) |
| `GET` | `/ready` | Live readiness check pinging MySQL 8.4 & Redis 7.4 |
| `GET` | `/metrics` | Prometheus 0.0.4 exposition (restricted to internal networks) |
| `POST` | `/api/v1/auth/login` | Issues HMAC-SHA256 JWT (`admin@example.com` or `user1@example.com` / `Password123!`) |
| `GET` | `/api/v1/auth/me` | Bearer JWT required — returns caller's request-scoped `AuthContext` |
| `GET` | `/api/v1/admin/summary` | Bearer JWT + `admin` role required (`403` for non-admin) |
| `GET` | `/api/v1/users` | Paginated, filterable (`status`, `role`), allowlisted sorting (`sort`, `order`) |
| `GET` | `/api/v1/users/{id}` | Cached user lookup (`CachedUserRepository`) |
| `POST` | `/api/v1/users` | Strict validation (`422`), bcrypt hash, duplicate check (`409`), returns `201` |
| `PUT` | `/api/v1/users/{id}` | Updates user & invalidates Redis cache |
| `DELETE` | `/api/v1/users/{id}` | Deletes user & invalidates cache (`204`) |
| `GET` | `/api/v1/products` | Paginated, filterable (`category`, `active`), allowlisted sorting |
| `GET` | `/api/v1/products/{id}` | Stampede-protected Redis cache-aside lookup |
| `POST` | `/api/v1/products` | Creates product & populates cache (`201`) |
| `GET` | `/api/v1/dashboard` | Sequential MySQL + Redis + HTTP aggregation baseline |
| `GET` | `/api/v1/dashboard/concurrent` | 7 parallel coroutine I/O branches (4 MySQL + 1 Redis + 2×20ms mock HTTP) |
| `GET` | `/api/v1/benchmark/json` | Deterministic 100-item JSON payload (`?count=1..500`) |

---

## 7. Automated Testing & Code Quality

```bash
make format-check       # PHP-CS-Fixer (PSR-12 + strict_types)
make analyse            # PHPStan level: max (0 errors across 141 files)
make test               # All 5 PHPUnit 13 suites inside OpenSwoole container (33 tests, 179 assertions)
make test-unit          # Unit tests (Container, Router, HTTP, Pipeline, Metrics, Validators, JWT)
make test-integration   # Real MySQL 8.4 + Redis 7.4 + Transactions + Rate Limiter
make test-functional    # End-to-end HTTP via Nginx -> OpenSwoole
make test-concurrency   # 32 concurrent DB coroutines, 40 Redis coroutines, pool exhaustion & 100-req multi-user state isolation
```

---

## 8. Benchmarks (Measured Results — OpenSwoole vs PHP-FPM)

### Benchmark Architecture

```mermaid
flowchart LR
    K6["k6 Load Generator\n(Warm-up + Measured)"] -->|"Profile bench-swoole\n(Isolated Run 1)"| SW["Nginx -> OpenSwoole 26.11\n2.0 CPU / 1024M / 4 Workers"]
    K6 -->|"Profile bench-fpm\n(Isolated Run 2)"| FPM["Nginx -> PHP-FPM 8.5\n2.0 CPU / 1024M / 32 Static"]
    SW & FPM --> Infra["MySQL 8.4 + Redis 7.4 + Mock Upstream (20ms)"]
    K6 --> JSON["benchmarks/results/latest/*.json"]
    JSON --> Py["generate-report.py (matplotlib)"] --> Report["REPORT.md + 5 PNG Charts"]
```

### Measured Head-to-Head Results

> **Hardware & Environment**: Intel Core i7-8565U (8 vCPUs), 15,845 MiB RAM, Ubuntu Linux 7.0.0, Docker 29.10.1. Both runtimes ran isolated with identical `2.0 CPU / 1024 MiB` container caps, PHP `8.5.13` + OPcache Tracing JIT, production authoritative classmaps, 30 VUs, 2s warm-up + 8s measured pass. Full report in [`benchmarks/results/REPORT.md`](benchmarks/results/REPORT.md).

| Scenario | Runtime | RPS | p50 (ms) | p95 (ms) | p99 (ms) | Error % | Avg CPU % | Peak RAM (MiB) |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| **A: Health (`/health`)** | **OpenSwoole** | **8,868.3** | 1.05 | 2.83 | 12.00 | 0.00% | 98.2% | **29.7** |
| **A: Health (`/health`)** | PHP-FPM | 1,326.7 | 1.18 | 2.88 | 60.03 | 0.07% | 73.9% | 48.5 |
| **B: JSON Serialization (100 items)** | **OpenSwoole** | **3,115.0** | 2.42 | 7.62 | 43.51 | 0.00% | 89.3% | **31.3** |
| **B: JSON Serialization (100 items)** | PHP-FPM | 260.6 | 41.14 | 42.79 | 43.08 | 0.10% | 16.4% | 54.9 |
| **C: MySQL Read (Paginated)** | **OpenSwoole** | **3,449.6** | 6.84 | 34.89 | 42.47 | 0.02% | 159.6% | **38.9** |
| **C: MySQL Read (Paginated)** | PHP-FPM | 521.6 | 8.41 | 62.79 | 67.40 | 0.05% | 72.5% | 68.6 |
| **D: MySQL Write (Bcrypt + Insert)** | **OpenSwoole** | **42.4** | 456.54 | 1,423.02 | 1,848.76 | **0.00%** | 169.8% | **39.6** |
| **D: MySQL Write (Bcrypt + Insert)** | PHP-FPM | 21.3 | 513.20 | 1,202.25 | 15,010.44 | 1.56% | 108.5% | 63.0 |
| **E: Redis Cache Hit** | **OpenSwoole** | **9,530.5** | 2.35 | 5.35 | 26.21 | 0.00% | 160.8% | **38.8** |
| **E: Redis Cache Hit** | PHP-FPM | 607.8 | 4.39 | 76.35 | 85.93 | 0.05% | 81.0% | 63.8 |
| **F: Concurrent I/O (7 branches)** | **OpenSwoole** | **1,035.3** | **25.16** | **46.37** | **53.41** | **0.00%** | 107.1% | 68.9 |
| **F: Concurrent I/O (7 branches)** | PHP-FPM | 147.8 | 53.21 | 83.11 | 92.32 | 0.09% | 62.2% | 60.3 |

*Independent `wrk` cross-check (`4 threads, 32 connections, 5s` on `GET /health` via Nginx → OpenSwoole): **19,461.36 RPS** (`p50 = 828 µs`, `97,547` requests, 0 errors).*

### Honest Analysis of Trade-offs
- **Where OpenSwoole dominates (6.6×–15.7× RPS)**: Minimal JSON, serialization, cached Redis reads, pooled MySQL reads, and concurrent I/O fan-out—eliminating per-request bootstrap, TCP handshakes, and blocking sequential upstream waits while using ~40% less container memory.
- **Where CPU-bound work narrows the gap (Scenario D)**: `POST /api/v1/users` runs `PASSWORD_BCRYPT` (cost 10). Coroutines cannot parallelize synchronous CPU hashing; OpenSwoole still delivered 2× higher RPS with 0.00% errors (vs 1.56% 15s timeouts on PHP-FPM), while completed-request p95 latency was comparable.
- **High-concurrency saturation (Scenario G, 60–100 VUs)**: When downstream MySQL/mock-upstream saturated on the single host, OpenSwoole gracefully queued coroutines at **0.00% error rate** (328 RPS, p95 411ms), whereas PHP-FPM suffered `1.00%–1.50%` 15-second timeouts (`p99 > 13,000ms`) once VUs exceeded `pm.max_children = 32`.

![Throughput Comparison](benchmarks/results/latest/throughput_comparison.png)
![p95 Latency Comparison](benchmarks/results/latest/latency_comparison.png)
![Concurrency Scaling](benchmarks/results/latest/concurrency_scaling.png)

Reproduce locally:
```bash
make benchmark-smoke    # Quick OpenSwoole check
make benchmark-compare  # Isolated OpenSwoole vs PHP-FPM + charts + REPORT.md
make benchmark-full     # Extended multi-repetition run
```

---

## 9. Observability (Prometheus & Grafana)

- **Grafana (`http://localhost:3000`)** auto-provisions the Prometheus datasource and 3 dashboards from [`monitoring/grafana/dashboards/`](monitoring/grafana/dashboards/):
  1. **Application Performance**: RPS, p50/p95/p99 latency, error rate, active requests, active/peak coroutines, worker count, PHP worker memory usage, requests by status & route.
  2. **Infrastructure & Containers**: Host CPU/RAM/Disk/Network (`node-exporter`), per-container CPU & memory (`cAdvisor`), Nginx active connections (`nginx-exporter`).
  3. **Database & Cache**: MySQL connections, QPS, slow queries (`mysqld-exporter`), Redis memory & ops/s (`redis-exporter`), application cache hit ratio, pool active/idle gauges, pool acquisition wait & query latency p95.
- **Prometheus (`http://localhost:9090`)** scrapes all 7 targets every 5s and evaluates 6 alert rules ([`docker/prometheus/alerts.yml`](docker/prometheus/alerts.yml)).

---

## 10. CI/CD Pipeline

```mermaid
flowchart LR
    PR["Push / Pull Request"] --> Lint["PHP-CS-Fixer + composer validate"]
    Lint --> Stan["PHPStan level: max"]
    Stan --> Unit["PHPUnit Unit Suite"]
    Unit --> Build["Build OpenSwoole & PHP-FPM Images"]
    Build --> Full["Docker Compose Up + Migrate + Seed"]
    Full --> Suites["Integration + Functional + Concurrency Tests"]
    PR --> Sec["Security Workflow: composer audit + Trivy + Gitleaks"]
    Manual["workflow_dispatch"] --> Bench["k6 Smoke / Compare Benchmark Artifact"]
```

---

## 11. Security Considerations

- Zero hardcoded secrets in Git; `.env` is gitignored and `.env.example` documents all variables.
- MySQL and Redis are confined to an `internal: true` Docker network with zero exposed host ports.
- `/metrics` is blocked externally by Nginx and scraped internally by Prometheus over `monitoring`.
- Prepared statements everywhere (`ATTR_EMULATE_PREPARES => false`), allowlisted sort columns, non-root `app` container user, security headers, safe production error responses (`APP_DEBUG=false`), and atomic Redis rate limiting. See [`docs/security.md`](docs/security.md).

---

## 12. Known Limitations & Roadmap

### Known Limitations
- Benchmarks were executed on a single local Docker host (client, Nginx, PHP, MySQL, and Redis sharing one machine); absolute RPS reflects local hardware rather than distributed multi-node capacity.
- `OpenSwoole\Table` shared-memory metrics have a fixed row capacity (`8192`) per node; multi-replica horizontal deployments should rely on Prometheus scraping each replica and aggregating via PromQL (`sum by (...)`).
- `openswoole/core` requires `ext-openswoole >= 26.2.0`; the PHP-FPM baseline Dockerfile installs via `--ignore-platform-req=ext-openswoole` and strictly uses non-Swoole adapters.

### Roadmap
- [ ] OpenTelemetry distributed tracing (W3C `traceparent` propagation across coroutines & SQL spans).
- [ ] Graceful zero-downtime blue/green worker reload automation via `SIGUSR1` + readiness draining.
- [ ] Optional HTTP/2 & gRPC internal microservice transport benchmark.
- [ ] Distributed multi-node k6 benchmark deployment manifests (Terraform/Kubernetes).

---

## 13. License

Released under the [MIT License](LICENSE).

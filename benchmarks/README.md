# Reproducible Benchmarking Suite

This directory contains the reproducible **k6** and **wrk** benchmark suite comparing:

1. **Custom PHP 8.5 + OpenSwoole 26.11.1** (persistent workers, coroutine I/O, per-worker MySQL & Redis pools)
2. **PHP 8.5 + Nginx + PHP-FPM** (equivalent production baseline running the exact same codebase, extensions, OPcache JIT, and database schema)

## Scenarios

| Scenario | Endpoint | What It Measures |
|---|---|---|
| **A — Minimal JSON** | `GET /health` | Pure HTTP server, proxy, and framework kernel overhead |
| **B — JSON Serialization** | `GET /api/v1/benchmark/json?count=100` | Native PHP 8.5 JSON encoding throughput |
| **C — MySQL Read** | `GET /api/v1/users?page=N&per_page=20` | Pooled vs per-request MySQL 8.4 paginated queries |
| **D — MySQL Write** | `POST /api/v1/users` | Bcrypt hashing + MySQL 8.4 insert + unique index write |
| **E — Redis Cache Hit** | `GET /api/v1/products/{id}` | Warmed Redis 7.4 cache-aside read latency |
| **F — Concurrent I/O** | `GET /api/v1/dashboard/concurrent` | 7 parallel coroutine I/O branches (MySQL + Redis + 2×20ms HTTP) vs sequential PHP-FPM |
| **G — Stress / Concurrency Scaling** | `GET /api/v1/dashboard/concurrent` (10 → 30 → 60 → 100 VUs) | Saturation behavior & latency scaling under increasing concurrency |

## Running Benchmarks

```bash
# Quick smoke check (OpenSwoole only)
make benchmark-smoke

# Head-to-head comparison (OpenSwoole vs PHP-FPM) + report & charts
make benchmark-compare

# Full extended comparison (longer duration & multiple repetitions)
make benchmark-full

# Regenerate charts & REPORT.md from latest JSON results
make benchmark-report
```

Results are stored as machine-readable JSON + PNG charts in `benchmarks/results/latest/` and summarized in `benchmarks/results/REPORT.md`.

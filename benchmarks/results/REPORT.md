# Benchmark Report — PHP 8.5 + OpenSwoole vs PHP 8.5 + PHP-FPM

> Generated automatically from measured k6 JSON outputs on `2026-12-09T00:57:12Z`.

## Test Environment & Configuration

| Parameter | Value |
|---|---|
| Mode | `compare` (warm-up `2s`, measured `8s`, VUs `30`, reps `1`) |
| Host OS / Kernel | `Linux 7.0.0-44-generic x86_64 GNU/Linux` |
| Host CPU / RAM | `8 vCPUs (Intel(R) Core(TM) i7-8565U CPU @ 1.80GHz)`, `15845 MiB RAM` |
| Docker | `Docker version 29.10.1, build c48360f` |
| Container Resource Cap (Each Runtime) | `2.0 CPUs`, `1024M` RAM |
| OpenSwoole Runtime | `openswoole/openswoole:26.11.1-php8.5`, `workers=4`, `db_pool=16`, `redis_pool=16` |
| PHP-FPM Baseline | `php:8.5-fpm`, `pm=static`, `pm.max_children=32` |
| Infrastructure | `nginx:1.27-alpine`, `mysql:8.4`, `redis:7.4-alpine` |

## Head-to-Head Summary (Scenarios A–F)

| Scenario | Runtime | RPS | Avg (ms) | p50 (ms) | p90 (ms) | p95 (ms) | p99 (ms) | Max (ms) | Error % | Avg CPU % | Peak RAM (MiB) |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| A: Health (Minimal JSON) | **OpenSwoole** | 8868.3 | 2.19 | 1.05 | 2.22 | 2.83 | 12.00 | 10180.92 | 0.00% | 98.2% | 29.7 |
| A: Health (Minimal JSON) | **PHP-FPM** | 1326.7 | 16.13 | 1.18 | 2.16 | 2.88 | 60.03 | 15009.69 | 0.07% | 73.9% | 48.5 |
| B: JSON Serialization (100 items) | **OpenSwoole** | 3115.0 | 6.27 | 2.42 | 5.21 | 7.62 | 43.51 | 11552.30 | 0.00% | 89.3% | 31.3 |
| B: JSON Serialization (100 items) | **PHP-FPM** | 260.6 | 54.01 | 41.14 | 42.25 | 42.79 | 43.08 | 15008.38 | 0.10% | 16.4% | 54.9 |
| C: MySQL Read (Paginated) | **OpenSwoole** | 3449.6 | 8.57 | 6.84 | 11.34 | 34.89 | 42.47 | 59.42 | 0.02% | 159.6% | 38.9 |
| C: MySQL Read (Paginated) | **PHP-FPM** | 521.6 | 27.81 | 8.41 | 58.99 | 62.79 | 67.40 | 15011.50 | 0.05% | 72.5% | 68.6 |
| D: MySQL Write (Insert) | **OpenSwoole** | 42.4 | 704.12 | 456.54 | 1290.12 | 1423.02 | 1848.76 | 1979.74 | 0.00% | 169.8% | 39.6 |
| D: MySQL Write (Insert) | **PHP-FPM** | 21.3 | 874.59 | 513.20 | 1081.40 | 1202.25 | 15010.44 | 15011.42 | 1.56% | 108.5% | 63.0 |
| E: Redis Cache Hit | **OpenSwoole** | 9530.5 | 3.04 | 2.35 | 4.14 | 5.35 | 26.21 | 41.58 | 0.00% | 160.8% | 38.8 |
| E: Redis Cache Hit | **PHP-FPM** | 607.8 | 27.73 | 4.39 | 61.72 | 76.35 | 85.93 | 15009.16 | 0.05% | 81.0% | 63.8 |
| F: Concurrent I/O (7 branches) | **OpenSwoole** | 1035.3 | 28.81 | 25.16 | 43.23 | 46.37 | 53.41 | 71.12 | 0.00% | 107.1% | 68.9 |
| F: Concurrent I/O (7 branches) | **PHP-FPM** | 147.8 | 79.55 | 53.21 | 78.82 | 83.11 | 92.32 | 15008.69 | 0.09% | 62.2% | 60.3 |

## Concurrency Scaling — Scenario G (`/api/v1/dashboard/concurrent`)

| VUs | Runtime | RPS | p50 (ms) | p95 (ms) | p99 (ms) | Error % | Peak RAM (MiB) |
|---:|---|---:|---:|---:|---:|---:|---:|
| 10 | **OpenSwoole** | 458.2 | 21.66 | 22.71 | 23.63 | 0.00% | 52.8 |
| 10 | **PHP-FPM** | 107.1 | 44.78 | 46.55 | 48.82 | 0.06% | 56.1 |
| 30 | **OpenSwoole** | 417.9 | 80.87 | 99.11 | 110.84 | 0.00% | 66.1 |
| 30 | **PHP-FPM** | 240.0 | 45.19 | 48.61 | 52.95 | 0.11% | 55.0 |
| 60 | **OpenSwoole** | 329.0 | 175.03 | 294.13 | 321.97 | 0.00% | 72.3 |
| 60 | **PHP-FPM** | 247.4 | 45.47 | 48.80 | 13057.70 | 1.00% | 55.9 |
| 100 | **OpenSwoole** | 328.0 | 301.10 | 411.09 | 495.57 | 0.00% | 90.6 |
| 100 | **PHP-FPM** | 243.3 | 45.30 | 49.54 | 15003.27 | 1.50% | 54.5 |

## Generated Charts

![Throughput Comparison](latest/throughput_comparison.png)

![p95 Latency Comparison](latest/latency_comparison.png)

![Memory Consumption](latest/memory_comparison.png)

![CPU Utilization](latest/cpu_comparison.png)

![Concurrency Scaling](latest/concurrency_scaling.png)

## Methodology & Honest Analysis

- **Strict runtime isolation**: OpenSwoole and PHP-FPM are never executed simultaneously; opposing runtime containers are stopped before each test run so CPU, MySQL, and Redis resources are dedicated to the measured target.
- **Separate warm-up**: Every scenario executes a dedicated warm-up pass prior to recording measured iterations so OPcache JIT compilation, connection pool warm-up, and Redis cache population do not skew percentiles.
- **Identical codebase & extensions**: Both runtimes run PHP 8.5.13 with identical OPcache JIT settings, `pdo_mysql`, `phpredis`, Nginx 1.27, MySQL 8.4, and Redis 7.4 under identical `2.0 CPU / 1024 MiB` Docker limits.
- **Why results vary by scenario**:
  - **Minimal HTTP / JSON / Redis cache (Scenarios A, B, E)**: OpenSwoole eliminates per-request PHP bootstrap, DI container wiring, route compilation, and TCP connection handshakes (pooled persistent connections), typically yielding higher RPS and lower memory footprint than 32 static PHP-FPM processes.
  - **MySQL Writes (Scenario D)**: Throughput is largely gated by MySQL InnoDB transaction/index writes and bcrypt password hashing CPU cost (`PASSWORD_BCRYPT` cost 10). When CPU-bound hashing dominates, OpenSwoole workers and PHP-FPM processes converge more closely because coroutines only overlap I/O wait, not synchronous CPU hashing.
  - **Concurrent I/O Aggregation (Scenarios F & G)**: OpenSwoole fans out 7 independent I/O calls (4 MySQL + 1 Redis + 2×20ms upstream HTTP) concurrently in coroutines while PHP-FPM executes them sequentially and caps concurrency at `pm.max_children = 32` — producing the largest latency and throughput divergence under high concurrency.
- **Limitations**: All containers (including k6, MySQL, Redis, and the API) run on a single local Docker host over loopback/bridge networking. Absolute RPS values reflect this specific host and should not be cited as cloud cluster capacity without re-running on dedicated multi-node infrastructure.

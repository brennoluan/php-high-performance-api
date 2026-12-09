# Observability — Prometheus, Exporters & Grafana

## Architecture

- **Application Metrics (`app:9501/metrics`)**: Served directly over the internal `monitoring` network from `SwooleTableMetricsStorage` + `PrometheusMetricsRegistry` (Prometheus 0.0.4 text format). Public access to `/metrics` via Nginx is blocked outside private Docker CIDRs (`403 Forbidden`).
- **Exporters**:
  - `nginx-exporter` (`nginx/nginx-prometheus-exporter:1.4.1`) scrapes Nginx internal `:8081/stub_status`.
  - `mysqld-exporter` (`prom/mysqld-exporter:v0.17.2`) connects using a dedicated least-privilege MySQL `exporter` account.
  - `redis-exporter` (`oliver006/redis_exporter:v1.67.0-alpine`) exports Redis memory, hits, commands, and connectivity (`redis_up`).
  - `node-exporter` (`prom/node-exporter:v1.9.0`) exports host CPU, RAM, disk, and network counters.
  - `cadvisor` (`gcr.io/cadvisor/cadvisor:v0.51.0`) exports per-container CPU, working-set memory, and uptime.

## Application Metric Families

| Metric | Type | Labels | Description |
|---|---|---|---|
| `http_requests_total` | Counter | `method`, `route`, `status` | Total HTTP requests (normalized bounded route templates) |
| `http_request_duration_seconds` | Histogram | `method`, `route` | Request latency distribution (1ms to 5s buckets) |
| `http_requests_in_flight` | Gauge | — | Currently executing HTTP requests across all workers |
| `http_request_errors_total` | Counter | `method`, `route`, `status_class` | Total 4xx / 5xx responses |
| `swoole_workers` | Gauge | — | Configured OpenSwoole worker processes |
| `swoole_coroutines_active` | Gauge | — | Active coroutines |
| `swoole_coroutines_max` | Gauge | — | Peak / configured max coroutines |
| `database_connections_active` | Gauge | `worker` | Currently borrowed MySQL connections per worker |
| `database_connections_idle` | Gauge | `worker` | Idle MySQL connections waiting in pool per worker |
| `database_pool_wait_seconds` | Histogram | — | Connection pool acquisition wait latency |
| `database_query_duration_seconds` | Histogram | `operation` | MySQL query execution duration (`select`, `insert`, `update`, `delete`, `transaction`) |
| `redis_connections_active` | Gauge | `worker` | Currently borrowed Redis connections per worker |
| `redis_cache_hits_total` | Counter | `cache` | Cache hits by cache namespace (`users`, `products`) |
| `redis_cache_misses_total` | Counter | `cache` | Cache misses by cache namespace |
| `php_memory_usage_bytes` | Gauge | `worker` | Current worker PHP memory allocation |
| `php_memory_peak_bytes` | Gauge | `worker` | Peak worker PHP memory allocation |

## Alert Rules (`docker/prometheus/alerts.yml`)

Six active alert rules monitor:
1. `HighHttpErrorRate` (> 5% 5xx over 2m)
2. `HighP95Latency` (route p95 > 500ms for 2m)
3. `HighPhpWorkerMemoryUsage` (worker > 200 MiB for 2m)
4. `DatabasePoolExhaustion` (pool wait p95 > 100ms or zero idle connections under load)
5. `RedisUnavailable` (`redis_up == 0`)
6. `SwooleWorkersUnavailable` (`up{job="php-api"} == 0` or `swoole_workers < 1`)

## Auto-Provisioned Grafana Dashboards

Open `http://localhost:3000` (default credentials in `.env`). Three dashboards load automatically via `monitoring/grafana/provisioning/`:
1. **Application Performance** (`application.json`)
2. **Infrastructure & Containers** (`infrastructure.json`)
3. **Database & Cache** (`database.json`)

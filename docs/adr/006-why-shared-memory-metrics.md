# ADR 006 — Why OpenSwoole\Table Shared-Memory Metrics Architecture

## Status
Accepted

## Context
A multi-worker OpenSwoole HTTP server runs multiple OS worker processes (`worker_num = 4`). Storing Prometheus counters/histograms in process-local PHP arrays only exposes whichever single worker handles `GET /metrics`, producing broken observability. Pushing every HTTP request metric to Redis would add network latency on the hot path.

## Decision
Allocate an `OpenSwoole\Table` shared-memory table in the Master process **before** `$server->start()` (`App\Runtime\Metrics\SwooleTableMetricsStorage`).
- Row keys are hashed via `xxh128` (32 hex chars) to respect `OpenSwoole\Table`'s 63-byte key limit while storing the full metric sample key in a dedicated 256-byte string column.
- Metric values are stored as 64-bit fixed-point integers scaled by `1_000_000` (`TYPE_INT`, 8 bytes) so `Table::incr()` performs exact lock-protected atomic integer updates across all workers with zero floating-point drift.
- `PrometheusMetricsRegistry` strictly allowlists metric names and label keys (dropping arbitrary labels such as `user_id` or raw dynamic URLs) to enforce bounded cardinality.

## Consequences
- **Positive**: Sub-microsecond metric updates on the request hot path, 100% consistent multi-worker scrape output on `/metrics`, zero external dependencies.
- **Negative / Trade-offs**: Fixed table capacity (8,192 rows) requires strictly bounded labels (which is also a Prometheus best practice).

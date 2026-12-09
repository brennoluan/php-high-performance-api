# Benchmarking Methodology

See also `benchmarks/README.md` and the latest generated report in `benchmarks/results/REPORT.md`.

## Principles

1. **Strict isolation**: OpenSwoole (`bench-swoole` profile) and PHP-FPM (`bench-fpm` profile) never run at the same time. Before starting a runtime, the opposing runtime is stopped.
2. **Equal resource caps**: Both `app-bench-swoole` and `app-fpm` are capped at `2.0 CPUs` and `1024M` RAM, running production autoloaders (`--no-dev --classmap-authoritative`), identical PHP 8.5.13 + OPcache JIT, identical Nginx bench config (`access_log off`, `gzip off`, keep-alive on), and identical MySQL 8.4 / Redis 7.4 datasets.
3. **Separate warm-up**: Every scenario runs a dedicated warm-up k6 invocation before the measured run so JIT compilation, connection pool creation, and Redis cache warming do not distort measured percentiles.
4. **Honest reporting**: All numbers in `benchmarks/results/REPORT.md` and `README.md` are parsed directly from k6 JSON summaries and `docker stats` telemetry by `benchmarks/scripts/generate-report.py`. Nothing is hardcoded or fabricated.

## Load Profiles Supported

`benchmarks/k6/lib/common.js` supports:
- `smoke` (quick sanity check)
- `constant` (steady VU load)
- `ramp` (gradual ramp-up and cool-down)
- `spike` (sudden 3× VU burst)
- `soak` (extended endurance run for memory-leak detection)
- `scenario-g-stress.js` + stepped VUs (`10 -> 30 -> 60 -> 100`) for saturation analysis.

## Running & Reproducing

```bash
make benchmark-smoke      # Quick OpenSwoole verification
make benchmark-compare    # Full OpenSwoole vs PHP-FPM comparison + REPORT.md + PNG charts
make benchmark-full       # Extended 30s x 2 repetitions comparison
make benchmark-report     # Regenerate REPORT.md & charts from benchmarks/results/latest/
./benchmarks/scripts/run-wrk.sh http://localhost:8080/health 4 32 10s
```

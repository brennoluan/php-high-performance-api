# Troubleshooting Guide

## Docker Network Subnet Pool Exhausted
If `docker compose up` fails with `all predefined address pools have been fully subnetted`, `docker-compose.yml` explicitly assigns `10.85.1.0/24`, `10.85.2.0/24`, and `10.85.3.0/24` to avoid colliding with default `172.x`/`192.168.x` networks. Adjust those `/24` ranges in `docker-compose.yml` if your host uses `10.85.x.x`.

## `API must be called in the coroutine` in CLI Commands
Coroutine connection pools (`OpenSwoole\Coroutine\Channel`) require an active OpenSwoole coroutine context. `bin/console.php` explicitly sets `APP_RUNTIME=cli` so migrations and seeders use `DirectPdoPool`. Any custom CLI scripts should either set `APP_RUNTIME=cli` or wrap execution in `OpenSwoole\Coroutine::run(...)`.

## `k6` Permission Denied Writing Benchmark Summaries
`grafana/k6` runs as UID `12345`. `benchmarks/scripts/run-benchmark.sh` passes `--user "$(id -u):$(id -g)"` so JSON summaries written into `benchmarks/results/latest/` inherit host ownership cleanly.

## Prometheus Target Shows `down`
1. Check `docker compose ps` to confirm all containers are healthy.
2. Verify `/metrics` internally: `docker compose exec app curl -fsS http://127.0.0.1:9501/metrics | head`.
3. Verify MySQL exporter credentials match `DB_EXPORTER_PASSWORD` in `.env` (note: MySQL `docker-entrypoint-initdb.d` scripts only run on a fresh volume; run `make clean && make dev` if you changed passwords after initial volume creation).

## PHPStan / PHPUnit on Host Without `ext-openswoole`
All quality targets (`make test`, `make analyse`, `make format-check`) execute inside the PHP 8.5 + OpenSwoole container so `ext-openswoole` is present natively. If running Composer on a host without `ext-openswoole`, pass `--ignore-platform-req=ext-openswoole`; `phpstan.neon` scans `vendor/openswoole/ide-helper/src` so static analysis works both inside and outside Docker.

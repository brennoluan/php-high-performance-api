# Installation & Local Setup

## Requirements

- Docker Engine `>= 24.0` and Docker Compose `v2+` (verified on Docker `29.10.1` / Compose `v5.1.4`)
- `make` (optional, for convenience targets)
- Python 3 + `matplotlib` + `numpy` (only needed to regenerate PNG benchmark charts locally via `make benchmark-report`)
- Optional host PHP `8.5+` and Composer `2.9+` (all PHP commands also run inside the OpenSwoole container via `make`)

## Quick Start

```bash
git clone https://github.com/brennoluan/php-high-performance-api.git
cd php-high-performance-api

cp .env.example .env
make dev
```

`make dev` performs:
1. Builds the PHP 8.5 + OpenSwoole 26.11 container image (`openswoole/openswoole:26.11.1-php8.5`).
2. Starts all 12 services (OpenSwoole API, Nginx, MySQL 8.4, Redis 7.4, deterministic mock upstream, Prometheus, Grafana, and 5 exporters).
3. Runs SQL migrations (`php bin/console.php migrate`).
4. Seeds deterministic initial data (`php bin/console.php seed`: 501 users, 300 products, 1,000 orders).

## Verify Installation

```bash
curl -s http://localhost:8080/health
curl -s http://localhost:8080/ready
make test
make analyse
make format-check
```

## Service Endpoints

| Service | URL | Notes |
|---|---|---|
| API (via Nginx) | `http://localhost:8080` | Public HTTP entry point |
| Prometheus | `http://localhost:9090` | Targets & alert rules |
| Grafana | `http://localhost:3000` | Auto-provisioned dashboards (credentials in `.env`) |
| MySQL / Redis | Internal network only | Not exposed on host ports by default |

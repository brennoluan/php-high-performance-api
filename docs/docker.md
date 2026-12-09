# Docker Infrastructure Guide

## Services Overview

`docker-compose.yml` orchestrates 12 services across three isolated Docker bridge networks:
- `frontend` (`10.85.1.0/24`): Nginx reverse proxy and application workers.
- `backend` (`10.85.2.0/24`, `internal: true`): MySQL 8.4, Redis 7.4, deterministic mock upstream, and application workers. No outbound internet access and zero published host ports.
- `monitoring` (`10.85.3.0/24`): Prometheus, Grafana, and all 5 exporters (`node-exporter`, `cadvisor`, `mysqld-exporter`, `redis-exporter`, `nginx-exporter`).

## Multi-Stage PHP Dockerfiles

- `docker/php/Dockerfile` (`openswoole/openswoole:26.11.1-php8.5`):
  - `base`: installs `pdo_mysql`, `pcntl`, `redis` (`phpredis`), Composer `2.9`, `php.ini`, `opcache.ini`, and non-root `app` user (`uid 1000`).
  - `dev`: installs full dev dependencies (`phpunit`, `phpstan`, `php-cs-fixer`, `openswoole/ide-helper`) for container-native testing and static analysis.
  - `prod`: installs `--no-dev --classmap-authoritative` for minimal production footprint and benchmark parity.
- `docker/php/Dockerfile.fpm` (`php:8.5-fpm`):
  - Identical PHP 8.5 engine, `pdo_mysql`, `phpredis`, and `opcache.ini` (note: OPcache is built into PHP 8.5 core).
  - Configured with `pm = static` and `pm.max_children = 32` (`docker/php/fpm-www.conf`).

## Local Development vs Production TLS

- Local development mounts `docker/nginx/default.conf` on port `80` (published on `${API_PORT:-8080}`).
- Production deployments should mount TLS certificates and use `docker/nginx/production-tls.conf.example`, which enforces HTTP→HTTPS 301 redirects, TLS 1.2/1.3, HTTP/2, HSTS, and denies all external access to `/metrics`.

## Common Commands

```bash
docker compose up -d --build
docker compose ps
docker compose logs -f app nginx
docker compose down
```

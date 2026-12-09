# Security Architecture & Hardening

## Implemented Controls

- **Environment-based secrets**: All database passwords, Redis auth, Grafana admin password, and `JWT_SECRET` are injected via environment variables (`.env` is gitignored; `.env.example` contains placeholders only).
- **Least-privilege database accounts**:
  - Application connects as `api_user` scoped strictly to `${DB_DATABASE}`.
  - `mysqld-exporter` connects as a dedicated `exporter` user with `PROCESS, REPLICATION CLIENT, SELECT` and `MAX_USER_CONNECTIONS 5`.
- **Internal network isolation**: MySQL (`3306`), Redis (`6379`), OpenSwoole (`9501`), and `mock-upstream` (`8082`) are NOT published on host ports. `backend` network is marked `internal: true`.
- **Restricted internal `/metrics`**: Nginx allows `/metrics` only from private RFC1918/loopback CIDRs (and denies all external requests in `production-tls.conf.example`).
- **SQL injection prevention**: 100% PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`, plus strict column allowlists for dynamic `ORDER BY` sorting.
- **Input validation & size limits**: Nginx `client_max_body_size 2m`, OpenSwoole `package_max_length = 2MB`, strict `JsonSerializer` with depth cap, and `RequestValidator` returning structured `422` errors.
- **Authentication & Authorization**: Constant-time HMAC-SHA256 JWT verification (`hash_equals`), bcrypt password hashing, and role-based `AuthorizationMiddleware` (`401` vs `403`).
- **Atomic rate limiting**: Dual-layer protection via Nginx `limit_req_zone` + Redis Lua atomic `RedisRateLimiter` (`429 Too Many Requests` + `X-RateLimit-*` headers).
- **Security headers & safe errors**: `SecurityHeadersMiddleware` sets `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store`, and `Content-Security-Policy`. `ExceptionHandlerMiddleware` suppresses exception classes, file paths, and stack traces when `APP_DEBUG=false`.
- **Non-root container**: Production and dev OpenSwoole images execute as non-root user `app` (`uid 1000`).
- **Automated security CI**: `.github/workflows/security.yml` runs `composer audit --locked`, Trivy container image scanning, and Gitleaks secret scanning, alongside Dependabot weekly updates.

## Production Secret Management Recommendation

In production orchestrators (Kubernetes, Docker Swarm, ECS), replace `.env` files with Docker Secrets / KMS-backed secret mounts and rotate `JWT_SECRET` periodically.

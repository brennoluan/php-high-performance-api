# ADR 002 — Why Nginx as a Reverse Proxy in Front of OpenSwoole

## Status
Accepted

## Context
Although OpenSwoole includes a native HTTP server, exposing application workers directly to untrusted internet traffic forces workers to absorb slowloris clients, TLS handshakes, HTTP/2 multiplexing, gzip compression, and static perimeter rate limiting.

## Decision
Place **Nginx 1.27** in front of OpenSwoole using HTTP/1.1 persistent upstream keep-alive (`keepalive 64`, `proxy_http_version 1.1`, `proxy_set_header Connection ""`). Disable `http_compression` inside OpenSwoole and delegate gzip, TLS termination (production template), client body limits, real-IP forwarding, perimeter rate limiting, and `/metrics` IP restriction to Nginx.

## Consequences
- **Positive**: OpenSwoole workers stay focused on fast in-memory PHP/coroutine execution; Nginx shields workers from slow clients and provides standard `/stub_status` telemetry via `nginx-prometheus-exporter`.
- **Negative / Trade-offs**: Adds one local network hop (~0.1–0.2ms on loopback/bridge), which is negligible compared to its operational and security benefits.

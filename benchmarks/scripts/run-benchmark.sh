#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

MODE="${1:-compare}"
DURATION="${BENCH_DURATION:-15s}"
WARMUP_DURATION="${BENCH_WARMUP:-4s}"
VUS="${BENCH_VUS:-30}"
REPETITIONS="${BENCH_REPETITIONS:-1}"

if [[ "$MODE" == "smoke" ]]; then
  DURATION="6s"
  WARMUP_DURATION="2s"
  VUS="15"
  REPETITIONS="1"
elif [[ "$MODE" == "full" ]]; then
  DURATION="30s"
  WARMUP_DURATION="6s"
  VUS="40"
  REPETITIONS="2"
fi

OUT_DIR="${ROOT_DIR}/benchmarks/results/latest"
mkdir -p "$OUT_DIR"
rm -f "$OUT_DIR"/*.json "$OUT_DIR"/*.png

COMPOSE_CMD=(docker compose -f docker-compose.yml -f docker-compose.benchmark.yml)

# Capture honest host & software metadata
cat > "${OUT_DIR}/environment.json" <<EOF
{
  "captured_at": "$(date -u +"%Y-%m-%dT%H:%M:%SZ")",
  "mode": "${MODE}",
  "duration": "${DURATION}",
  "warmup_duration": "${WARMUP_DURATION}",
  "vus": ${VUS},
  "repetitions": ${REPETITIONS},
  "os": "$(uname -srmo)",
  "cpu_cores": $(nproc),
  "cpu_model": "$(grep -m1 'model name' /proc/cpuinfo | cut -d: -f2 | xargs || echo 'unknown')",
  "ram_total_mb": $(LC_ALL=C free -m | awk '/^Mem:/{print $2}'),
  "docker_version": "$(docker --version)",
  "container_limits": {"cpus": "2.0", "memory": "1024M"},
  "openswoole_config": {"image": "openswoole/openswoole:26.11.1-php8.5", "workers": 4, "db_pool_size": 16, "redis_pool_size": 16},
  "php_fpm_config": {"image": "php:8.5-fpm", "pm": "static", "pm_max_children": 32},
  "mysql_version": "mysql:8.4",
  "redis_version": "redis:7.4-alpine",
  "nginx_version": "nginx:1.27-alpine"
}
EOF

sample_resources() {
  local container="$1"
  local out_file="$2"
  local stop_file="$3"
  echo "[]" > "$out_file"
  local samples=()
  while [[ ! -f "$stop_file" ]]; do
    local line
    line=$(docker stats --no-stream --format '{{.CPUPerc}}|{{.MemUsage}}' "$container" 2>/dev/null || true)
    if [[ -n "$line" ]]; then
      samples+=("$line")
    fi
    sleep 1
  done
  python3 - "$out_file" "${samples[@]}" <<'PY'
import json, re, sys

out_path = sys.argv[1]
raw_samples = sys.argv[2:]
cpus = []
mems_mb = []

def to_mb(val_str):
    m = re.match(r'([0-9.]+)\s*([A-Za-z]+)', val_str.strip())
    if not m:
        return 0.0
    v = float(m.group(1))
    unit = m.group(2).lower()
    if unit.startswith('g'):
        return v * 1024.0
    if unit.startswith('k'):
        return v / 1024.0
    return v

for s in raw_samples:
    parts = s.split('|')
    if len(parts) != 2:
        continue
    cpu_str = parts[0].replace('%', '').strip()
    mem_used = parts[1].split('/')[0].strip()
    try:
        cpus.append(float(cpu_str))
        mems_mb.append(to_mb(mem_used))
    except ValueError:
        pass

data = {
    "sample_count": len(cpus),
    "cpu_avg_pct": round(sum(cpus) / len(cpus), 2) if cpus else 0.0,
    "cpu_max_pct": round(max(cpus), 2) if cpus else 0.0,
    "mem_avg_mb": round(sum(mems_mb) / len(mems_mb), 2) if mems_mb else 0.0,
    "mem_max_mb": round(max(mems_mb), 2) if mems_mb else 0.0,
}
with open(out_path, 'w') as f:
    json.dump(data, f, indent=2)
PY
}

cleanup_bench_users() {
  docker compose exec -T mysql sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "DELETE FROM users WHERE email LIKE \"bench_%\";"' >/dev/null 2>&1 || true
}

run_scenario() {
  local runtime="$1"
  local base_url="$2"
  local container="$3"
  local script="$4"
  local key="$5"
  local scenario_vus="${6:-$VUS}"
  local scenario_dur="${7:-$DURATION}"

  echo ">>> [${runtime}] Warm-up ${key} (${WARMUP_DURATION}, ${scenario_vus} VUs)..."
  "${COMPOSE_CMD[@]}" --profile benchmark run --rm --user "$(id -u):$(id -g)" \
    -e "BASE_URL=${base_url}" \
    -e "RUNTIME_NAME=${runtime}" \
    -e "LOAD_PROFILE=constant" \
    -e "VUS=${scenario_vus}" \
    -e "DURATION=${WARMUP_DURATION}" \
    -e "RUN_ID=warmup_${runtime}_$(date +%s)" \
    k6 run --quiet "/benchmarks/k6/${script}" >/dev/null 2>&1 || true

  for rep in $(seq 1 "$REPETITIONS"); do
    local summary_rel="/benchmarks/results/latest/${runtime}_${key}_rep${rep}.json"
    local stats_file="${OUT_DIR}/${runtime}_${key}_rep${rep}_stats.json"
    local stop_file="/tmp/bench_stop_${runtime}_${key}_${rep}"
    rm -f "$stop_file"

    sample_resources "$container" "$stats_file" "$stop_file" &
    local sampler_pid=$!

    echo ">>> [${runtime}] Measuring ${key} rep ${rep}/${REPETITIONS} (${scenario_dur}, ${scenario_vus} VUs)..."
    "${COMPOSE_CMD[@]}" --profile benchmark run --rm --user "$(id -u):$(id -g)" \
      -e "BASE_URL=${base_url}" \
      -e "RUNTIME_NAME=${runtime}" \
      -e "LOAD_PROFILE=constant" \
      -e "VUS=${scenario_vus}" \
      -e "DURATION=${scenario_dur}" \
      -e "RUN_ID=${runtime}_${key}_${rep}_$(date +%s)" \
      -e "SUMMARY_OUT=${summary_rel}" \
      k6 run --quiet "/benchmarks/k6/${script}" || true

    touch "$stop_file"
    wait "$sampler_pid" || true
    rm -f "$stop_file"
  done

  if [[ "$key" == "scenario_d_mysql_write" ]]; then
    cleanup_bench_users
  fi
}

run_runtime_suite() {
  local runtime="$1"
  local profile="$2"
  local base_url="$3"
  local container="$4"

  echo "============================================================"
  echo " Starting isolated runtime: ${runtime} (profile: ${profile})"
  echo "============================================================"

  # Stop the opposing runtime so CPU/DB/Redis are never shared unfairly
  "${COMPOSE_CMD[@]}" --profile bench-swoole --profile bench-fpm stop app app-bench-swoole nginx-bench-swoole app-fpm nginx-fpm >/dev/null 2>&1 || true
  "${COMPOSE_CMD[@]}" up -d mysql redis mock-upstream
  "${COMPOSE_CMD[@]}" --profile "$profile" up -d --build

  # Wait until endpoint responds 200
  for i in $(seq 1 30); do
    if "${COMPOSE_CMD[@]}" --profile benchmark run --rm --entrypoint sh k6 -c "wget -qO- ${base_url}/health >/dev/null 2>&1"; then
      break
    fi
    sleep 1
  done

  run_scenario "$runtime" "$base_url" "$container" "scenario-a-health.js" "scenario_a_health"
  run_scenario "$runtime" "$base_url" "$container" "scenario-b-json.js" "scenario_b_json"
  run_scenario "$runtime" "$base_url" "$container" "scenario-c-mysql-read.js" "scenario_c_mysql_read"
  run_scenario "$runtime" "$base_url" "$container" "scenario-d-mysql-write.js" "scenario_d_mysql_write"
  run_scenario "$runtime" "$base_url" "$container" "scenario-e-redis-cache.js" "scenario_e_redis_cache"
  run_scenario "$runtime" "$base_url" "$container" "scenario-f-concurrent-io.js" "scenario_f_concurrent_io"

  # Scenario G — Concurrency Scaling & Stress Test (10, 30, 60, 100 VUs)
  for step_vus in 10 30 60 100; do
    run_scenario "$runtime" "$base_url" "$container" "scenario-f-concurrent-io.js" "scenario_g_vus_${step_vus}" "$step_vus" "8s"
  done

  # Stop benchmark runtime cleanly
  "${COMPOSE_CMD[@]}" --profile "$profile" stop >/dev/null 2>&1 || true
}

# Ensure k6 image is present
docker image inspect grafana/k6:latest >/dev/null 2>&1 || docker pull grafana/k6:latest

# Ensure DB is migrated & seeded identically before starting
docker compose up -d mysql redis mock-upstream app
docker compose exec -T app php bin/console.php migrate
docker compose exec -T app php bin/console.php seed
cleanup_bench_users

if [[ "$MODE" == "smoke" ]]; then
  run_runtime_suite "openswoole" "bench-swoole" "http://nginx-bench-swoole" "php-high-performance-api-app-bench-swoole-1"
else
  run_runtime_suite "openswoole" "bench-swoole" "http://nginx-bench-swoole" "php-high-performance-api-app-bench-swoole-1"
  run_runtime_suite "php_fpm" "bench-fpm" "http://nginx-fpm" "php-high-performance-api-app-fpm-1"
fi

# Restore main dev/observability stack
docker compose up -d app nginx prometheus grafana

echo "Benchmark suite completed. Generating report and charts..."
python3 "${ROOT_DIR}/benchmarks/scripts/generate-report.py"

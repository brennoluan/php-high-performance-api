#!/usr/bin/env bash
set -euo pipefail

URL="${1:-http://localhost:8080/health}"
THREADS="${2:-4}"
CONNECTIONS="${3:-64}"
DURATION="${4:-15s}"

if ! command -v wrk >/dev/null 2>&1; then
  echo "wrk is not installed on this host."
  exit 1
fi

echo "Running wrk cross-check against ${URL} (threads=${THREADS}, connections=${CONNECTIONS}, duration=${DURATION})..."
wrk -t"${THREADS}" -c"${CONNECTIONS}" -d"${DURATION}" --latency "${URL}"

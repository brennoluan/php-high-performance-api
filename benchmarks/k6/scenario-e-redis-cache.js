import http from 'k6/http';
import { check } from 'k6';
import { getBaseUrl, getProfileOptions, buildSummaryHandler } from './lib/common.js';

export const options = Object.assign(
  {
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
    thresholds: {
      http_req_failed: ['rate<0.01'],
    },
  },
  getProfileOptions()
);

const BASE_URL = getBaseUrl();

export function setup() {
  // Pre-warm cache keys 1..20 so measured phase evaluates pure Redis cache hits
  for (let id = 1; id <= 20; id++) {
    http.get(`${BASE_URL}/api/v1/products/${id}`);
  }
}

export default function () {
  const id = (__ITER % 20) + 1;
  const res = http.get(`${BASE_URL}/api/v1/products/${id}`, {
    headers: { Accept: 'application/json' },
  });
  check(res, {
    'status is 200': (r) => r.status === 200,
  });
}

export const handleSummary = buildSummaryHandler('scenario_e_redis_cache');

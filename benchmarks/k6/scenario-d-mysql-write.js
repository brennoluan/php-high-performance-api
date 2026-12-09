import http from 'k6/http';
import { check } from 'k6';
import { getBaseUrl, getProfileOptions, buildSummaryHandler } from './lib/common.js';

export const options = Object.assign(
  {
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
    thresholds: {
      http_req_failed: ['rate<0.02'],
    },
  },
  getProfileOptions()
);

const BASE_URL = getBaseUrl();
const RUN_ID = __ENV.RUN_ID || `${Date.now()}`;

export default function () {
  const email = `bench_${RUN_ID}_vu${__VU}_it${__ITER}@example.com`;
  const payload = JSON.stringify({
    name: `Bench User ${__VU}-${__ITER}`,
    email: email,
    password: 'Password123!',
    role: 'user',
  });

  const res = http.post(`${BASE_URL}/api/v1/users`, payload, {
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
  });

  check(res, {
    'status is 201': (r) => r.status === 201,
  });
}

export const handleSummary = buildSummaryHandler('scenario_d_mysql_write');

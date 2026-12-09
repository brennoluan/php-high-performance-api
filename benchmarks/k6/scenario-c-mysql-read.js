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

export default function () {
  const page = (__ITER % 10) + 1;
  const res = http.get(`${BASE_URL}/api/v1/users?page=${page}&per_page=20`, {
    headers: { Accept: 'application/json' },
  });
  check(res, {
    'status is 200': (r) => r.status === 200,
  });
}

export const handleSummary = buildSummaryHandler('scenario_c_mysql_read');

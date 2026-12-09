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

export default function () {
  const res = http.get(`${BASE_URL}/api/v1/dashboard/concurrent`, {
    headers: { Accept: 'application/json' },
  });
  check(res, {
    'status is 200': (r) => r.status === 200,
  });
}

export const handleSummary = buildSummaryHandler('scenario_f_concurrent_io');

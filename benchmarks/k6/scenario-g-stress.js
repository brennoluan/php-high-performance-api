import http from 'k6/http';
import { check } from 'k6';
import { getBaseUrl, buildSummaryHandler } from './lib/common.js';

const STEP_DURATION = __ENV.STEP_DURATION || '8s';

export const options = {
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  stages: [
    { duration: STEP_DURATION, target: 10 },
    { duration: STEP_DURATION, target: 30 },
    { duration: STEP_DURATION, target: 60 },
    { duration: STEP_DURATION, target: 100 },
    { duration: STEP_DURATION, target: 150 },
    { duration: '5s', target: 0 },
  ],
};

const BASE_URL = getBaseUrl();

export default function () {
  const res = http.get(`${BASE_URL}/api/v1/dashboard/concurrent`, {
    headers: { Accept: 'application/json' },
  });
  check(res, {
    'status is 200': (r) => r.status === 200,
  });
}

export const handleSummary = buildSummaryHandler('scenario_g_stress');

export function getBaseUrl() {
  return (__ENV.BASE_URL || 'http://nginx').replace(/\/+$/, '');
}

export function getProfileOptions() {
  const profile = __ENV.LOAD_PROFILE || 'constant';
  const vus = parseInt(__ENV.VUS || '30', 10);
  const duration = __ENV.DURATION || '15s';

  switch (profile) {
    case 'smoke':
      return {
        vus: 10,
        duration: '8s',
      };
    case 'ramp':
      return {
        stages: [
          { duration: '10s', target: Math.ceil(vus / 2) },
          { duration: '20s', target: vus },
          { duration: '10s', target: 0 },
        ],
      };
    case 'spike':
      return {
        stages: [
          { duration: '5s', target: 10 },
          { duration: '10s', target: vus * 3 },
          { duration: '10s', target: 10 },
          { duration: '5s', target: 0 },
        ],
      };
    case 'soak':
      return {
        vus: vus,
        duration: __ENV.DURATION || '5m',
      };
    case 'constant':
    default:
      return {
        vus: vus,
        duration: duration,
      };
  }
}

export function buildSummaryHandler(scenarioName) {
  return function handleSummary(data) {
    const outPath = __ENV.SUMMARY_OUT;
    const reqs = data.metrics.http_reqs ? data.metrics.http_reqs.values : {};
    const dur = data.metrics.http_req_duration ? data.metrics.http_req_duration.values : {};
    const failed = data.metrics.http_req_failed ? data.metrics.http_req_failed.values : {};
    const vusMax = data.metrics.vus_max ? data.metrics.vus_max.values : {};

    const compact = {
      scenario: scenarioName,
      runtime: __ENV.RUNTIME_NAME || 'unknown',
      profile: __ENV.LOAD_PROFILE || 'constant',
      timestamp: new Date().toISOString(),
      rps: reqs.rate || 0,
      total_requests: reqs.count || 0,
      error_rate: failed.rate || 0,
      vus_max: vusMax.max || 0,
      latency_ms: {
        avg: dur.avg || 0,
        min: dur.min || 0,
        p50: dur.med || 0,
        p90: dur['p(90)'] || 0,
        p95: dur['p(95)'] || 0,
        p99: dur['p(99)'] || 0,
        max: dur.max || 0,
      },
    };

    const result = {
      stdout:
        `\n[${compact.runtime} | ${scenarioName}] ` +
        `RPS=${compact.rps.toFixed(1)} | ` +
        `p50=${compact.latency_ms.p50.toFixed(2)}ms | ` +
        `p95=${compact.latency_ms.p95.toFixed(2)}ms | ` +
        `p99=${compact.latency_ms.p99.toFixed(2)}ms | ` +
        `err=${(compact.error_rate * 100).toFixed(2)}%\n`,
    };

    if (outPath) {
      result[outPath] = JSON.stringify(compact, null, 2);
    }

    return result;
  };
}

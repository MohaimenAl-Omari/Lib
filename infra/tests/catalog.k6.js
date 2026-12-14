import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
    scenarios: {
        catalog: {
            executor: 'constant-vus',
            vus: 200,
            duration: __ENV.LIBRARY_LOAD_DURATION || '60s',
        },
    },
    thresholds: {
        http_req_duration: ['p(95)<2000'],
        http_req_failed: ['rate<0.01'],
        checks: ['rate>0.99'],
    },
    insecureSkipTLSVerify: __ENV.LIBRARY_INSECURE_LOCAL_TLS === '1',
};

export default function () {
    const base = __ENV.LIBRARY_TEST_URL || 'http://127.0.0.1:8000';
    const result = http.get(`${base}/api/catalog?q=Load%20Test%20Title&type=book`, {
        headers: { Accept: 'application/json', Cookie: __ENV.LIBRARY_SESSION_COOKIE },
        redirects: 0,
    });
    check(result, {
        'search returns the seeded catalog': (response) => response.status === 200 && response.json('total') >= 300,
    });
    sleep(1);
}

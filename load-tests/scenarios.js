import http from 'k6/http';
import { check } from 'k6';
import exec from 'k6/execution';
import { Counter, Trend } from 'k6/metrics';
import { md5 } from 'k6/crypto';

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:15000').replace(/\/$/, '');
const RATE = Number(__ENV.RATE || 1667);
const DURATION = __ENV.DURATION || '1m';
const managerEmail = __ENV.LOAD_EMAIL || 'load-manager-0001@example.test';
const password = __ENV.LOAD_PASSWORD || 'LoadTestPass1!';
const pollToken = __ENV.LOAD_POLL_TOKEN || 'load-poll-0001';
const stationId = __ENV.LOAD_STATION_ID || '';
const lockedResults = new Counter('result_locked_or_rejected');
const authenticatedReadDuration = new Trend('authenticated_read_duration', true);
const publicPollGetDuration = new Trend('public_poll_get_duration', true);
const writeDuration = new Trend('write_duration', true);
let publicVoteIteration = 0;
let previousVoteSessionHash = '';
const shares = { reads: 0.55, poll_get: 0.20, vote: 0.10, result_write: 0.10, login: 0.04, webhook: 0.01 };

function rate(share) { return Math.max(1, Math.round(RATE * share)); }

export const options = {
  discardResponseBodies: true,
  scenarios: {
    authenticated_reads: { executor: 'constant-arrival-rate', rate: rate(shares.reads), timeUnit: '1s', duration: DURATION, preAllocatedVUs: Number(__ENV.READ_VUS || 200), maxVUs: Number(__ENV.MAX_VUS || 2000), exec: 'authenticatedRead' },
    public_poll_get: { executor: 'constant-arrival-rate', rate: rate(shares.poll_get), timeUnit: '1s', duration: DURATION, preAllocatedVUs: Number(__ENV.POLL_VUS || 100), maxVUs: Number(__ENV.MAX_VUS || 2000), exec: 'publicPollGet' },
    public_votes: { executor: 'constant-arrival-rate', rate: rate(shares.vote), timeUnit: '1s', duration: DURATION, preAllocatedVUs: Number(__ENV.VOTE_VUS || 100), maxVUs: Number(__ENV.MAX_VUS || 2000), exec: 'publicVote' },
    result_submissions: { executor: 'constant-arrival-rate', rate: rate(shares.result_write), timeUnit: '1s', duration: DURATION, preAllocatedVUs: Number(__ENV.WRITE_VUS || 100), maxVUs: Number(__ENV.MAX_VUS || 2000), exec: 'resultWrite' },
    login: { executor: 'constant-arrival-rate', rate: rate(shares.login), timeUnit: '1s', duration: DURATION, preAllocatedVUs: 20, maxVUs: 500, exec: 'loginRequest' },
    webhooks: { executor: 'constant-arrival-rate', rate: rate(shares.webhook), timeUnit: '1s', duration: DURATION, preAllocatedVUs: 10, maxVUs: 200, exec: 'deliveryReport' },
  },
  thresholds: {
    http_req_failed: ['rate<0.0005'],
    http_req_duration: ['p(95)<300', 'p(99)<800'],
    authenticated_read_duration: ['p(95)<150', 'p(99)<400'],
    public_poll_get_duration: ['p(95)<80'],
    write_duration: ['p(95)<300', 'p(99)<800'],
  },
};

export function setup() {
  const response = http.post(`${BASE_URL}/api/auth/login`, JSON.stringify({ email: managerEmail, password }), {
    headers: { 'Content-Type': 'application/json' }, tags: { route: 'login_setup' }, responseType: 'text',
  });
  check(response, { 'load manager login succeeds': (r) => r.status === 200 });
  const data = response.json();
  return { token: data?.token || '' };
}

export function authenticatedRead(data) {
  const routes = ['/api/results?limit=50', '/api/stations?limit=50', '/api/agents?limit=50', '/api/profile', '/api/auth/me'];
  const path = routes[Math.floor(Math.random() * routes.length)];
  const response = http.get(`${BASE_URL}${path}`, { headers: { Authorization: `Bearer ${data.token}` }, tags: { route: path.split('?')[0] } });
  authenticatedReadDuration.add(response.timings.duration);
  check(response, { 'authenticated read succeeds': (r) => r.status === 200 });
}

export function publicPollGet() {
  const response = http.get(`${BASE_URL}/api/public/poll/${pollToken}`, { tags: { route: 'public_poll_get' } });
  publicPollGetDuration.add(response.timings.duration);
  check(response, { 'public poll is available': (r) => r.status === 200 });
}

export function publicVote() {
  publicVoteIteration += 1;
  const duplicate = publicVoteIteration % 50 === 0;
  const hash = duplicate && previousVoteSessionHash !== ''
    ? previousVoteSessionHash
    : `${exec.vu.idInTest}-${publicVoteIteration}-${Date.now()}`;
  previousVoteSessionHash = hash;
  const response = http.post(`${BASE_URL}/api/public/poll/${pollToken}/vote`, JSON.stringify({
    session_hash: hash,
    answers: { q1: 'yes' },
    voter_status: 'unregistered',
    location: { county: 'Nairobi' },
  }), { headers: { 'Content-Type': 'application/json' }, tags: { route: 'public_poll_vote' }, responseCallback: http.expectedStatuses(200, 409) });
  writeDuration.add(response.timings.duration);
  check(response, { 'vote accepted or duplicate': (r) => r.status === 200 || r.status === 409 });
}

export function resultWrite() {
  if (!stationId) {
    lockedResults.add(1, { reason: 'LOAD_STATION_ID_not_set' });
    return;
  }
  const agentNo = (exec.scenario.iterationInTest % 50000) + 1;
  const token = md5(`load-session-${agentNo}`, 'hex');
  const response = http.post(`${BASE_URL}/api/results`, JSON.stringify({
    station_id: stationId,
    results_data: { candidate_a: 120, candidate_b: 80 },
    stats: { registered: 800 },
  }), { headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json', Origin: __ENV.CONTRACT_ORIGIN || 'http://localhost:5173' }, tags: { route: 'result_submit' }, responseCallback: http.expectedStatuses(201, 403) });
  writeDuration.add(response.timings.duration);
  if (response.status !== 201) lockedResults.add(1, { status: String(response.status) });
  check(response, { 'result accepted once or rejected by submission lock': (r) => r.status === 201 || r.status === 403 });
}

export function loginRequest() {
  const agentNo = ((exec.vu.idInTest - 1) % 50000) + 1;
  const agentEmail = `load-agent-${String(agentNo).padStart(6, '0')}@example.test`;
  const response = http.post(`${BASE_URL}/api/auth/login`, JSON.stringify({ email: agentEmail, password }), {
    headers: { 'Content-Type': 'application/json' }, tags: { route: 'login' },
  });
  check(response, { 'login succeeds': (r) => r.status === 200 });
}

export function deliveryReport() {
  const response = http.post(`${BASE_URL}/api/sms/delivery-report`, JSON.stringify({ MessageSid: `load-${exec.vu.idInTest}-${exec.scenario.iterationInTest}`, MessageStatus: 'delivered' }), {
    headers: { 'Content-Type': 'application/json' }, tags: { route: 'sms_delivery_report' },
  });
  check(response, { 'delivery report acknowledged': (r) => r.status === 200 });
}

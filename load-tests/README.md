# k6 load tests

The traffic profile is controlled by `BASE_URL`, `RATE`, `DURATION`, `MAX_VUS`, and the per-scenario VU environment variables. The six scenarios use the specified 55/20/10/10/4/1 percent split. Set `LOAD_EMAIL`, `LOAD_PASSWORD`, `LOAD_POLL_TOKEN`, and `LOAD_STATION_ID` from the disposable seed dataset.

Run with k6 installed:

```sh
BASE_URL=http://127.0.0.1:15000 RATE=50 DURATION=1m k6 run load-tests/scenarios.js
BASE_URL=https://api.example.test RATE=1667 DURATION=60m k6 run load-tests/scenarios.js
```

For the 5,000 rps headroom plan use `RATE=5000 DURATION=15m`. Run two load generators and split the configured `RATE` across them. Result submission is a one-shot write per agent because Flask locks a submitted agent; repeated attempts are expected 403s, recorded in `result_locked_or_rejected`, not successful write throughput. The test requires an active synthetic poll.

Seed a fresh disposable database with `python load-tests/seed.py --scale 1`. Lower `--scale` for smoke runs. The full dataset represents the brief's 1 admin, 200 managers, 50k agents, 100k stations, 5M results, 500 polls, 20M votes and 1M sessions.

# Flask and PHP performance baseline

## Current status

The Phase 0 capacity gate is **not complete**. The 100,000 rpm SLO, 3x
headroom, latency targets, and failure behavior have not been measured. No
capacity number is claimed.

The Flask HTTP contract suite passed 84/84 checks with rate limiting enabled.
The clean PostgreSQL 16.16, Redis 7, PgBouncer, and Flask stack now starts using
the phase-zero port override documented in `load-tests/README.md`.

The disposable database contains 200 managers, 50,000 agents, 100,000 stations,
500 polls, 5,000,000 results, and 15,000,001 poll votes. Vote seeding was
stopped at the owner's direction. No additional vote or session rows are being
seeded; the 1 million session target and full-volume load baseline remain
unmeasured.

The PHP HTTP contract suite passes 84/84 checks with rate limiting enabled.
All 79 Flask API method/path pairs are registered in Laravel.
This suite checks unauthenticated behavior and shared error/header contracts;
it is not full valid-request parity coverage. The React production bundle builds
and is served by the PHP Compose profile; the manager signup/dashboard journey
passes on desktop and mobile, while the rest of the journey set remains open.

## Measurements

| Runtime | Scenario | Offered rate | p50 | p95 | p99 | Non-2xx/5xx | DB CPU | DB/PgBouncer connections | Result |
|---|---|---:|---:|---:|---:|---:|---:|---:|---|
| Flask | Smoke, 50 rps | pending | pending | pending | pending | pending | pending | pending | not run |
| Flask | Capacity, 1,667 rps for 60 min | pending | pending | pending | pending | pending | pending | pending | not run |
| PHP Octane | Smoke, 50 rps | pending | pending | pending | pending | pending | pending | pending | not run |
| PHP Octane | Capacity, 1,667 rps for 60 min | pending | pending | pending | pending | pending | pending | pending | not run |

The k6 scripts are in `load-tests/scenarios.js`. Run load generators from
separate hosts or containers and record
each result with the command, k6 summary, Docker resource samples, and database
connection counts. A single host run is not evidence for the 5,000 rps target.

## Known bottlenecks and blockers

- Vote uniqueness requires a PostgreSQL unique index, so each accepted vote
  writes PostgreSQL directly. The Redis Stream buffer is not implemented.
- Results and poll vote capacity has not been tested at full volume.
- No read replica is present in the local Compose stack. Production read
  routing and replica lag need an integration test.
- The frontend production build passes, but lint has 68 pre-existing errors and
  11 warnings. `npm audit` reports 25 advisories including 2 critical and a
  direct `xlsx` package issue with no automatic fix. These are recorded in
  `DISCREPANCIES.md`; the React files were not changed beyond API URL config.
- Contract checks against PHP are incomplete, so mixed-traffic results cannot
  yet demonstrate full end-to-end contract parity.

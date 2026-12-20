# Flask baseline

## Status

**Not measured.** No capacity, latency, DB CPU, or connection-count numbers are
reported because the required stack could not be brought up reproducibly.
Claiming a baseline from the current host would not meet the Phase 0 gate.

## Attempts and blockers

- `docker compose up -d db redis pgbouncer backend` failed because the Compose
  file references `edoburu/pgbouncer:1.21.0`, which the registry could not
  resolve. `edoburu/pgbouncer:latest` is available, but using an unpinned image
  would not be a repeatable baseline.
- The host PostgreSQL is 14.20. Pulling `postgres:16-alpine` timed out while
  downloading a layer. The existing databases were not used for load testing.
- The configured clean initialization sequence also fails in `schema.sql` at
  the `sms_campaigns` index before `migration_modules.sql` creates that table.
- The host runs Python 3.13.7, while the repo pins SQLAlchemy 2.0.23. Importing
  the Flask app raises an `AssertionError`; an isolated temporary installation
  with SQLAlchemy 2.1 allowed route inspection only. No repository dependencies
  were changed.

## Required rerun

Run the prescribed seed script and k6 scenarios against a clean PostgreSQL 16,
Redis 7 and pinned PgBouncer stack after the initialization and dependency
issues are addressed. Record each scenario's sustainable RPS, p50/p95/p99,
errors, DB CPU, DB/PgBouncer connections, and first bottleneck here. Until then,
the 100k rpm SLO and 3x headroom are unverified.

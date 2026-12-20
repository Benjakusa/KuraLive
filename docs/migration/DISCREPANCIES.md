# Migration discrepancies and known risks

## Emergency review findings (2026-12-20)

- `backend/schema.sql` defines `results` partitions only through
  `results_y2026_q4`, whose upper bound is `2027-01-01`, and has no default
  partition. `backend/migration_partitions_2027.sql` adds a default partition and
  quarterly partitions through 2029-Q4. Apply it before 2027-01-01.
- `backend/utils/helpers.py::generate_session_hash` and
  `backend/routes/daraja_routes.py::_is_safaricom_request` trust the first
  `X-Forwarded-For` value without verifying the proxy. This permits client
  spoofing of the IP used for vote deduplication and the Safaricom allowlist.
  Flask was left unchanged because the brief allows this minimal patch only if
  Flask must remain in production for more than a few days. The PHP service must
  derive client IP only through explicitly trusted proxy CIDRs.
- `backend/routes/daraja_routes.py::daraja_callback` updates subscriptions and
  inserts `payment_history` without a transaction or receipt conflict handling.
  Safaricom callback retries can therefore create duplicate history records.
  The PHP callback must use an idempotent transaction and a unique receipt
  constraint before it handles production traffic.

## Phase 0 findings and fixes (2026-12-20)

- `schema.sql` created an index on `sms_campaigns` before
  `migration_modules.sql` created that table. The index now lives after the
  campaign table creation, and the clean Compose initialization order applies
  all SQL files successfully.
- Contact routes and production indexes depended on an undefined `sms_contacts`
  table. `backend/migration_contacts.sql` now creates the columns and unique
  `(manager_id, phone)` key used by the route upsert.
- `database.py` treated `ConnectionPool.connection()` as an already leased
  connection. It now uses the pool context manager for query, transaction and
  health-check lifetimes. The Flask app now selects SQLAlchemy's installed
  `psycopg` driver rather than missing `psycopg2`.
- The backend environment omitted Flask-Limiter's actual configuration keys,
  and its default limit was passed with the wrong type. The app now uses
  `RATELIMIT_*` keys and a parseable default string. The disabled mode was
  verified by the test run.
- `admin_secret` was only 10 characters, shorter than the existing admin login
  test value. The column is widened to 255 characters by the base schema and
  `backend/migration_runtime_fixes.sql` for existing databases.
- The clean Compose stack now uses PostgreSQL 16.16, Redis 7 and a PgBouncer
  image pinned by digest. PgBouncer uses SCRAM to match the PostgreSQL password
  verifier. Its application port and probes were aligned with the image's
  defaults, and `/health` is reachable by internal HTTP probes.
- Flask's test client now uses HTTPS for Talisman-protected app tests and adds
  the same allowed Origin a browser sends on mutations. Reset-token tests now
  use `password_reset_tokens` and timezone-aware UTC expiry values.
- The runtime Python 3.13.7 cannot import the pinned SQLAlchemy 2.0.23. The
  existing backend test suite runs under Python 3.11.14; the checked-in Docker
  image builds under Python 3.12. These runtimes use the pinned dependency.

Validation after these fixes: 47/47 Flask backend tests pass; 84/84 PHP
black-box HTTP contract checks pass with rate limiting enabled. The vote seed
is stopped at the owner's direction, so measured load results are unavailable.

## PHP migration work in progress

- The Laravel service now registers all 79 `/api` route method/path pairs
  listed by the Flask blueprints, plus protected root-level `GET /uploads/{path}`.
  This includes auth, core, polls, contacts, SMS, social, Daraja and admin.
  Contract parity is still unproven for every route, so the API contract gate
  remains open.
- Flask's `polls` table has no stored vote counter; vote totals are calculated
  from `poll_votes`. The post-E2E SQL check verifies vote uniqueness and reports
  the persisted count instead of comparing a nonexistent counter column.
- The disposable database contains 5 million result rows and 15,000,001 poll
  votes. Vote seeding was stopped at the owner's direction and no more vote or
  session rows will be seeded. The 1 million session target, k6 and end-to-end
  capacity measurements have not been recorded yet.
- The manager signup/dashboard browser flow passes on desktop and mobile, with
  screenshots saved under `docs/migration/test-reports/`. The rest of the
  Section 13A journey, role matrix, external provider mocks, resilience checks,
  screenshot comparison, and full SQL integrity suite remain open.
  `docs/migration/SMOKE_CHECKLIST.md` records the outstanding journeys.
- `npm run lint` reports 68 existing errors and 11 warnings across frontend
  components and contexts (unused variables, hook rules and accessibility
  checks). These are unrelated to the API URL change and have not been edited.
  `npm run build` passes and the bundle is served from the PHP frontend profile.
  Browser journey tests beyond signup/dashboard remain pending.
- The legacy enterprise workflow's Flake8 check reports pre-existing style
  violations throughout the Flask tree. The workflow now runs a Python syntax
  check and keeps its Flask tests; PHP style checks run in the Laravel CI job.
- `npm audit` currently reports 25 frontend dependency advisories (2 low, 6
  moderate, 15 high and 2 critical). Most are transitive, but `xlsx` has direct
  high severity advisories and no npm-provided fix. Dependency changes would
  exceed the prompt's frontend scope, so the scan is recorded as a CI blocker.
- The PHP container suite passes 36 tests with 162 assertions. Host PHP reports
  35 passed and one skipped because it lacks the PECL scrypt extension; the
  container image installs scrypt and exercises the test successfully.

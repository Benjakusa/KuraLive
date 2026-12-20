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

## Phase 0 environment and schema findings (2026-12-20)

- The current Compose file initializes `backend/schema.sql` before
  `migration_modules.sql`. A clean PostgreSQL 14 test database fails while
  applying `schema.sql` at the `sms_campaigns` index because that table is only
  created by the later module migration. This is the configured Compose order,
  so a clean-install run is not reproducible as written. No Flask schema files
  were changed.
- `backend/migration_production.sql` and `backend/migrations.sql` create indexes
  on `sms_contacts`, but no checked-in SQL file creates that table. Applying
  `migration_production.sql` to a clean database then fails at its first
  `sms_contacts` index. The route code expects that table for contact import and
  lookup. The exact production table shape must be recovered from a real schema
  or source of truth before seeding or porting these endpoints; inventing it
  would risk contract and data loss.
- The available host PostgreSQL is 14.20, while the migration brief requires
  PostgreSQL 16. Docker Compose startup also fails before services start because
  the configured `edoburu/pgbouncer:1.21.0` image reference cannot be resolved.
  Contract and load baselines therefore have not been run against the required
  stack.
- The repository pins SQLAlchemy 2.0.23, which raises an `AssertionError` when
  imported under the available Python 3.13.7. The app imports after temporarily
  upgrading SQLAlchemy in an isolated `/tmp` virtual environment; no repository
  dependency was changed. This compatibility issue must be resolved or the
  baseline run under a supported Python version.
- Against a disposable local PostgreSQL 14 database, the existing Flask test
  run completed with 27 passed and 20 setup errors. The database errors show
  `database.py::get_db()` returning the context manager from
  `ConnectionPool.connection()` where callers expect a live connection. The
  test fixture also assumes `sms_contacts` exists, although no checked-in SQL
  creates it. These are pre-existing Flask/schema issues and were recorded
  rather than patched because the brief restricts Flask changes.

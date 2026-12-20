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

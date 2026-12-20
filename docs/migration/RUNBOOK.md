# PHP backend runbook

## Health and deployment

- `GET /health/live` checks only the worker process. Use it for liveness.
- `GET /health/ready` checks PostgreSQL and Redis with short timeouts. Use it
  for readiness; Redis unavailable reports `degraded` while the API remains
  available for endpoints that do not require Redis.
- Deploy API, worker, and scheduler processes from the same image and release.
  Keep the Flask Compose profile available during strangler cutover.
- Use `php artisan octane:reload` or replace an API pod to apply code changes.
  Octane workers recycle after the configured request count.

## PostgreSQL and PgBouncer

- The application uses PgBouncer transaction pooling and emulated PDO prepares.
  Do not add session-scoped state, advisory locks, or `LISTEN` calls to pooled
  requests.
- Check DB health, pool `cl_waiting`, active connections, and `pg_stat_activity`
  before raising worker or load-generator counts.
- If the database is saturated, lower API and worker concurrency first. Read
  requests return JSON 500 on a database error; accepted writes return success
  only after the database call completes.
- Apply numbered SQL files with `php artisan db:sql-migrate`. Do this once from
  a single release task, not independently from every API pod. Set
  `DATABASE_URL_DIRECT` to the PostgreSQL primary because concurrent index DDL
  cannot run through transaction-pooling PgBouncer.
- Run `php artisan db:partitions:maintain` daily. It creates the next four
  quarters and builds/attaches each agent/created_at child index concurrently.
  A non-empty
  `results_default` is a critical alert; move rows to their correct quarterly
  partitions before dropping the default partition.

## Redis and authentication

- Redis logical database 0 stores cache data, database 1 stores queues, and
  database 2 stores rate limits. Keep queue data on a non-evicting Redis
  instance in production.
- Session lookups use Redis and fall back to PostgreSQL when the cache is
  unavailable. Monitor Redis errors and the resulting database session lookup
  rate; Redis outage can raise database load sharply.
- Authenticated user data also has a per-worker, token-keyed 5-second cache
  capped at 10,000 entries. Logout and password changes clear the current
  worker's entry and Redis key. Manager/admin role/status changes and result
  submission clear all Redis session keys for that user; other workers can
  retain the previous safe user fields for at most five seconds.
- Rate-limit behavior is controlled by `DISABLE_RATE_LIMIT`; keep it false
  outside controlled load tests.
- Expired sessions are removed in batches by `php artisan sessions:purge-expired`.

## Queue and SMS delivery

- The worker consumes `sms` and `default` queues. SMS campaigns are sent in
  ten-recipient jobs with a three-attempt retry policy. Failed jobs are stored
  in Laravel's `failed_jobs` table.
- Check queue depth and failed jobs before replaying a failed SMS campaign.
  Twilio requests may have succeeded before a worker failure, so retries can
  deliver a duplicate message. Confirm with the provider before replaying.
- If Resend or Twilio is unavailable, queued jobs retry and then land in
  `failed_jobs`; API requests do not wait on campaign delivery.

## M-Pesa callback

- Configure `TRUSTED_PROXIES` with the actual ingress CIDRs. Do not trust
  arbitrary `X-Forwarded-For` values.
- Use `DARAJA_ENV=sandbox` until production credentials, callback URL, short
  code, and passkey are configured.
- Production callback requests are accepted only from the configured
  Safaricom CIDRs after trusted-proxy resolution. Receipt uniqueness makes
  repeated successful callbacks safe to process.
- A callback processing error returns `ResultCode: 1`; Safaricom can retry it.
  Check API logs and payment history by receipt before manual intervention.

## Capacity and recovery limits

- The 100,000 requests/minute steady-state target and 3x burst target have not
  passed load testing. Do not use those values for production sizing.
- No local read replica or multi-zone managed Redis is present in the local
  Compose stack. Validate replica routing, Redis failover, and node-loss
  recovery in the deployment environment.
- The local stack uses filesystem upload storage when no S3 bucket is
  configured. Production must configure private S3 storage and lifecycle rules.

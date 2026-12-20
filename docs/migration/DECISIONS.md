# Migration decisions

## Runtime: Laravel 13 + Octane/RoadRunner

Use Laravel 13 on PHP 8.3 or newer. As of this migration date, Laravel 13 supports PHP 8.3–8.5 and has security fixes scheduled through March 17, 2028, while Laravel 11 security support ended March 12, 2026. Laravel Octane supports RoadRunner, so use it for the persistent-worker runtime and keep the FPM profile for operational fallback. See [Laravel release support policy](https://laravel.com/php/docs/releases) and [Octane server support](https://laravel.com/php/docs/octane).

## Database access: PostgreSQL 16 through PgBouncer

Keep PostgreSQL and the checked-in SQL schema as the data model. Use transaction pooling for Laravel/PDO connections. Use explicit SQL for high-volume paths to avoid model hydration overhead; keep Eloquent for low-traffic admin modules. A read replica is an operational topology requirement, but it cannot be sized until the load baseline exists.

PDO emulates prepared statements on both PostgreSQL connections because the
current PgBouncer configuration runs transaction pooling without enabling
protocol-level prepared statement tracking. Revisit this alongside a PgBouncer
upgrade and explicit `max_prepared_statements` configuration.

The payment receipt uniqueness and poll vote time-series indexes each live in
their own single-statement SQL file so PostgreSQL can run `CREATE INDEX
CONCURRENTLY` outside an implicit multi-statement transaction. Results are
partitioned, so the agent/timestamp index is built concurrently on each child
table and attached to an `ON ONLY` parent index. The daily partition maintenance
command also attaches indexes for newly created quarters without locking the
full results table for a non-concurrent build.

## Redis separation

Use separate Redis databases or instances for cache, rate limits, and durable queues/vote streams so cache eviction cannot evict accepted work. Queue storage uses `noeviction` and AOF; cache can use LRU eviction. The local Compose stack can use one Redis process with separate DB indexes for development, while production should use separately configured instances or managed equivalents.

## Public poll reads and votes

Public poll GETs should be cached at Redis and the edge; vote writes must preserve PostgreSQL uniqueness on `(poll_id, session_hash)`. Buffered Redis Stream writes are the target production mode, but only after a replay/kill-worker test proves no acknowledged vote is lost. Direct PostgreSQL writes remain the fallback.

## Client IP and proxy trust

Never use an unverified `X-Forwarded-For` value. Trust only configured load balancer/CDN CIDRs and centralize client IP selection for rate limiting, vote dedupe and Safaricom allowlisting. This intentionally closes the spoofing issue recorded in `DISCREPANCIES.md`.

## Capacity claims

Do not set replica counts or database sizes by intuition. The brief's 100k rpm and 3x headroom goals remain acceptance targets, not claims, until measured using the seeded dataset and two load generators.

## Local Compose key

The local PHP Compose profile supplies a fixed non-secret development `APP_KEY`
and defaults `APP_DEBUG=true` so the HTTP-only local frontend can use the
contract-compatible non-Secure cookie. Deployments must set a unique generated
`APP_KEY` through their secret manager and `APP_DEBUG=false`, which enables the
Secure cookie; never reuse the Compose key outside local development.

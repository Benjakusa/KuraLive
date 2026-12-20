# KuraLive PHP API

Laravel 13 API running on PHP 8.3+, RoadRunner through Octane, PostgreSQL and
Redis. The Flask service remains the reference implementation until route
contract parity and the migration acceptance gates pass.

## Local stack

From the repository root, start the Octane stack with:

```sh
docker compose --profile php up --build
```

The PHP API listens on `http://localhost:8000`; the React frontend listens on
`http://localhost:5174`. The default Compose key is for local development only.
Set a unique `APP_KEY`, database URLs, Redis URLs, Daraja keys and other provider
credentials through a secret manager in every deployed environment.

To run the FPM fallback instead:

```sh
docker compose --profile php-fpm up --build
```

The FPM nginx endpoint is `http://localhost:8001`.

## Raw SQL schema

PostgreSQL's existing `backend/schema.sql` and numbered backend SQL files remain
the schema source of truth. PHP-specific idempotent SQL belongs in
`database/sql/` and is applied with:

```sh
php artisan db:sql-migrate
```

Fresh Compose databases apply the SQL files through PostgreSQL's
`docker-entrypoint-initdb.d` hook. Existing databases must run the Artisan
command during deployment.

## Development checks

```sh
composer install
vendor/bin/pint
vendor/bin/phpstan analyse
php artisan test
```

Feature tests use in-memory SQLite for fast request behavior checks. Full
PostgreSQL query and route contract integration still requires the Compose
stack and is tracked in `docs/migration/DISCREPANCIES.md`.

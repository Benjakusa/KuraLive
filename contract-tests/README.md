# Black-box API contract checks

The suite uses `BASE_URL` so it can run against Flask and PHP. Route authorization checks are generated from `docs/migration/INVENTORY.md`; request origin and the public webhook/poll error shapes are exercised over HTTP.

```sh
BASE_URL=http://127.0.0.1:15000 DISABLE_RATE_LIMIT=true python -m pytest -q contract-tests
```

`EXPECT_SECURE_COOKIE=true` enables the Secure cookie assertion when the target is served over HTTPS. Test accounts are isolated by process ID and should be run against a disposable database.

The existing Flask unit suite also covers password reset, login, duplicate signup, validation, manager scoping and admin pagination. The contract suite still needs full valid-request fixtures for every CRUD route and explicit 413/429 cases before Phase 0 is considered complete.

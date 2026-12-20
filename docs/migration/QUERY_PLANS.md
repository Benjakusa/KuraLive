# PostgreSQL query plans

These are single-run observations from the disposable PostgreSQL 16 Compose
database after the numbered SQL migrations and partition maintenance. They are
diagnostics, not load-test evidence; cache state and hardware affect timings.

## Public poll lookup

The `share_token` lookup used `idx_polls_share_token`, returned one row, and
executed in 0.159 ms.

## Poll vote page

Fetching the 100 newest votes for a poll used `idx_polls_share_token` followed
by `idx_poll_votes_poll_voted_at`. It returned 100 rows and executed in 1.274
ms.

## Agent result lookup

Before result partition maintenance, PostgreSQL scanned each quarterly
partition using its `agent_id` index and performed a top-N sort across the
append. Execution was 12.994 ms over the 5 million result dataset. After the
maintenance command attached `(agent_id, created_at DESC)` indexes to each
child, the same query used a `Merge Append` over those indexes and executed in
1.444 ms. The default partition was empty. No capacity conclusion is drawn from
these single-run timings.

Reproduce plans with `EXPLAIN (ANALYZE, BUFFERS)` using representative
identifiers and data volume. Save the query and complete plan here when
evaluating database changes.

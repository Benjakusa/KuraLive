# Load test results

## Status

No capacity or chaos acceptance run has been completed. The target of 100,000
requests/minute and the 3x headroom goal are unproven. See
[`BASELINE.md`](BASELINE.md) for the current seeded database inventory and
measurement table.

The owner directed that no more votes be seeded. The disposable database has
15,000,001 existing poll vote rows, but this is below the 20 million target and
there are no seeded load-test sessions. This document does not claim a capacity
result from that partial dataset.

## Required runs

| Plan | Target | Status |
|---|---:|---|
| Smoke | 50 rps for 1 minute | Not run |
| Capacity | 1,667 rps for 60 minutes | Not run |
| Headroom | 5,000 rps for 15 minutes | Not run |
| Spike | 20k to 250k rpm in 30 seconds, then 5 minutes | Not run |
| Soak | 1,667 rps for 4 hours | Not run |
| Vote abuse | Single and rotating source IPs | Not run |
| Chaos | API/worker, Redis, PgBouncer, DB latency/failover, S3 | Not run |

Record the exact command, generator count, offered rate, p50/p95/p99, response
codes, component CPU/memory, database/PgBouncer connection counts, write
reconciliation, and recovery time for each run. A single-host run cannot prove
the 5,000 rps target.

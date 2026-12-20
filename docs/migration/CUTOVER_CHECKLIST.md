# PHP cutover checklist

This checklist is not approved for production cutover. Keep Flask available as
the rollback target until each item is checked and the owner approves the
change window.

- [ ] Full PHP route contract parity passes, including valid requests for all
  route groups.
- [ ] Full desktop and mobile browser journeys pass with external providers
  mocked; attach reports and screenshots.
- [ ] 100k rpm SLO, 3x headroom, four-hour soak, and chaos tests pass.
- [ ] Read replica routing, PgBouncer sizing, Redis failover, queue limits and
  dead-letter handling are verified in production-like infrastructure.
- [ ] Secrets, S3, Daraja, SMS, and mail catcher/provider credentials are
  provisioned outside the repository.
- [ ] Apply numbered SQL migrations and verify partition maintenance before
  directing writes to PHP.
- [ ] Deploy PHP beside Flask against the same PostgreSQL and Redis services.
- [ ] Enable path-based routing gradually: public reads, authenticated reads,
  auth, ordinary writes, then payment and delivery callbacks.
- [ ] Compare shadow GET responses and watch error and latency SLOs at every
  traffic step: 1%, 10%, 50%, and 100%.
- [ ] Drain Flask queued work before switching each write route. Confirm both
  writers rely on the same database uniqueness constraints.
- [ ] Keep Flask deployable for 30 days after full cutover and schedule rollback
  owners and decision times.

The current status and unresolved gates are in
[`DISCREPANCIES.md`](DISCREPANCIES.md).

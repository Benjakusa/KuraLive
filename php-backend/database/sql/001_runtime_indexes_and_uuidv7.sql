ALTER TABLE polls ALTER COLUMN id SET DEFAULT uuid_generate_v7();
ALTER TABLE poll_votes ALTER COLUMN id SET DEFAULT uuid_generate_v7();

CREATE TABLE IF NOT EXISTS failed_jobs (
    id BIGSERIAL PRIMARY KEY,
    uuid UUID NOT NULL UNIQUE,
    connection TEXT NOT NULL,
    queue TEXT NOT NULL,
    payload TEXT NOT NULL,
    exception TEXT NOT NULL,
    failed_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_subscriptions_checkout_request
    ON subscriptions (checkout_request_id)
    WHERE checkout_request_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_sms_campaigns_queued
    ON sms_campaigns (created_at)
    WHERE status IN ('sending', 'scheduled');

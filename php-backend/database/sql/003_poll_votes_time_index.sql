CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_poll_votes_poll_voted_at
    ON poll_votes (poll_id, voted_at DESC);

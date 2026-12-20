-- Run with psql -v ON_ERROR_STOP=1 after the E2E suite.
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM poll_votes GROUP BY poll_id, session_hash HAVING COUNT(*) > 1
    ) THEN
        RAISE EXCEPTION 'duplicate poll votes found';
    END IF;
    IF EXISTS (
        SELECT 1 FROM payment_history WHERE mpesa_receipt IS NOT NULL
        GROUP BY mpesa_receipt HAVING COUNT(*) > 1
    ) THEN
        RAISE EXCEPTION 'duplicate M-Pesa receipts found';
    END IF;
    IF EXISTS (
        SELECT 1 FROM results r JOIN users u ON u.id = r.agent_id
        WHERE u.submission_status = 'Submitted'
        GROUP BY r.agent_id HAVING COUNT(*) > 1
    ) THEN
        RAISE EXCEPTION 'agent has multiple locked result submissions';
    END IF;
    IF EXISTS (SELECT 1 FROM results_default) THEN
        RAISE EXCEPTION 'results_default contains unpartitioned rows';
    END IF;
    IF EXISTS (
        SELECT 1 FROM user_sessions s LEFT JOIN users u ON u.id = s.user_id WHERE u.id IS NULL
    ) THEN
        RAISE EXCEPTION 'orphaned user sessions found';
    END IF;
    IF EXISTS (
        SELECT 1 FROM subscriptions s
        WHERE s.payment_confirmed = true
          AND NOT EXISTS (
              SELECT 1 FROM payment_history ph
              WHERE ph.manager_id = s.manager_id AND ph.mpesa_receipt = s.mpesa_receipt
          )
    ) THEN
        RAISE EXCEPTION 'confirmed subscription has no matching payment history';
    END IF;
    RAISE NOTICE 'Verified % persisted poll votes; the schema has no stored vote counter to compare',
        (SELECT COUNT(*) FROM poll_votes);
END $$;

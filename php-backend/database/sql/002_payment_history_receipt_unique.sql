CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS idx_payment_history_mpesa_receipt_unique
    ON payment_history (mpesa_receipt)
    WHERE mpesa_receipt IS NOT NULL;

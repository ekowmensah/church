-- Code-only rollback marker. Re-deploy the pre-0111 payment form, JavaScript
-- and payment-entry service before recording this rollback.
UPDATE schema_migrations
SET status = 'rolled_back',
    notes = CONCAT(COALESCE(notes, ''),
        ' Code rollback recorded; no payment or cheque evidence was removed.')
WHERE migration_key = '2026_11_25_0111_shared_cheque_payment_allocations';

-- Code-only rollback marker. Re-deploy the pre-0114 checkout, callback,
-- return and payment-history PHP files to restore the earlier behavior.
-- Existing payment intents and posted ledger rows are intentionally retained.

UPDATE schema_migrations
SET status = 'rolled_back'
WHERE migration_key = '2026_11_25_0114_member_portal_online_payment_integrity';


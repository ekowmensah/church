-- Phase 0111 is a coordinated code deployment marker. Confirm it after the
-- payment form, client controller and payment-entry service are deployed.
SELECT migration_key, migration_name, status, rollback_script, notes
FROM schema_migrations
WHERE migration_key = '2026_11_25_0111_shared_cheque_payment_allocations';

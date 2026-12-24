-- 2026_11_25_0111_shared_cheque_payment_allocations.sql
-- Purpose: record deployment of one-cheque/multiple-allocation payment entry
-- and responsive, non-scrolling payment review cards. Run Phase 0110 first
-- and deploy the matching PHP/JavaScript files together.

INSERT INTO schema_migrations
    (migration_key, migration_name, checksum_sha256, executed_by, execution_time_ms,
     status, rollback_script, notes)
VALUES
    ('2026_11_25_0111_shared_cheque_payment_allocations',
     'shared_cheque_payment_allocations', NULL, CURRENT_USER(), NULL, 'completed',
     '2026_11_25_0111_shared_cheque_payment_allocations.rollback.sql',
     'One shared bank and cheque number can fund multiple payment allocations in one manual batch; mixed cheque identities are rejected and responsive cards eliminate horizontal review scrolling.')
ON DUPLICATE KEY UPDATE migration_name = VALUES(migration_name), status = 'completed',
    rollback_script = VALUES(rollback_script), notes = VALUES(notes);

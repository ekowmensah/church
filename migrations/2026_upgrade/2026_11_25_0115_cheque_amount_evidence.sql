-- 2026_11_25_0115_cheque_amount_evidence.sql
-- Purpose: retain the cheque face value as evidence separately from each
-- payment allocation amount.

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS cheque_amount DECIMAL(12,2) NULL AFTER bank_name;

INSERT INTO schema_migrations
    (migration_key, migration_name, checksum_sha256, executed_by, execution_time_ms,
     status, rollback_script, notes)
VALUES
    ('2026_11_25_0115_cheque_amount_evidence',
     'cheque_amount_evidence', NULL, CURRENT_USER(), NULL, 'completed',
     '2026_11_25_0115_cheque_amount_evidence.rollback.sql',
     'Stores the cheque face value as informational evidence, separate from the payment allocation amount.')
ON DUPLICATE KEY UPDATE migration_name = VALUES(migration_name), status = 'completed',
    rollback_script = VALUES(rollback_script), notes = VALUES(notes);
-- Read-only verification for Phase 0115.

SELECT 'cheque_amount_column' AS check_name,
       IF(COUNT(*) = 1, 'PASS', 'FAIL') AS result, COUNT(*) AS observed
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'payments'
  AND COLUMN_NAME = 'cheque_amount'
  AND DATA_TYPE = 'decimal'
  AND IS_NULLABLE = 'YES'

UNION ALL

SELECT 'migration_recorded', IF(COUNT(*) = 1, 'PASS', 'FAIL'), COUNT(*)
FROM schema_migrations
WHERE migration_key = '2026_11_25_0115_cheque_amount_evidence'
  AND status = 'completed';
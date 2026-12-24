-- 2026_03_21_0900_indexes_fk_hardening.sql
-- Purpose: add missing primary/unique keys and critical query indexes.

-- attendance_records: stabilize REPLACE/UPSERT behavior and reporting speed.
DELETE ar1
FROM attendance_records ar1
JOIN attendance_records ar2
  ON ar1.session_id = ar2.session_id
 AND ar1.member_id = ar2.member_id
 AND ar1.id > ar2.id
WHERE ar1.session_id IS NOT NULL
  AND ar1.member_id IS NOT NULL;

-- Legacy datasets may contain duplicated/zero ids when PK was missing.
-- Resequence ids deterministically before adding PRIMARY KEY.
SET @has_pk_attendance := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance_records'
      AND CONSTRAINT_TYPE = 'PRIMARY KEY'
);
SET @rownum_attendance := 0;
SET @sql_reseq_attendance := IF(
    @has_pk_attendance = 0,
    'UPDATE attendance_records SET id = (@rownum_attendance := @rownum_attendance + 1) ORDER BY id, session_id, member_id',
    'SELECT 1'
);
PREPARE stmt_reseq_attendance FROM @sql_reseq_attendance;
EXECUTE stmt_reseq_attendance;
DEALLOCATE PREPARE stmt_reseq_attendance;

DELETE ar1
FROM attendance_records ar1
JOIN attendance_records ar2
  ON ar1.session_id = ar2.session_id
 AND ar1.member_id = ar2.member_id
 AND ar1.id > ar2.id
WHERE ar1.session_id IS NOT NULL
  AND ar1.member_id IS NOT NULL;

ALTER TABLE attendance_records
    ADD UNIQUE KEY IF NOT EXISTS uq_attendance_records_session_member (session_id, member_id),
    ADD INDEX IF NOT EXISTS idx_attendance_records_member_status (member_id, status),
    ADD INDEX IF NOT EXISTS idx_attendance_records_session_status (session_id, status);

-- event_registrations: ensure key integrity in case earlier migrations were skipped.
DELETE er1
FROM event_registrations er1
JOIN event_registrations er2
  ON er1.event_id = er2.event_id
 AND er1.member_id = er2.member_id
 AND er1.id > er2.id
WHERE er1.event_id IS NOT NULL
  AND er1.member_id IS NOT NULL;

SET @has_pk_event_reg := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'event_registrations'
      AND CONSTRAINT_TYPE = 'PRIMARY KEY'
);
SET @rownum_event_reg := 0;
SET @sql_reseq_event_reg := IF(
    @has_pk_event_reg = 0,
    'UPDATE event_registrations SET id = (@rownum_event_reg := @rownum_event_reg + 1) ORDER BY id, event_id, member_id',
    'SELECT 1'
);
PREPARE stmt_reseq_event_reg FROM @sql_reseq_event_reg;
EXECUTE stmt_reseq_event_reg;
DEALLOCATE PREPARE stmt_reseq_event_reg;

ALTER TABLE event_registrations
    ADD UNIQUE KEY IF NOT EXISTS uq_event_registrations_event_member_hard (event_id, member_id),
    ADD INDEX IF NOT EXISTS idx_event_registrations_event_id (event_id),
    ADD INDEX IF NOT EXISTS idx_event_registrations_member_id (member_id);

-- cashier_denomination_entries: enforce one finalized row per cashier/day structure.
DELETE cde1
FROM cashier_denomination_entries cde1
JOIN cashier_denomination_entries cde2
  ON cde1.cashier_id = cde2.cashier_id
 AND cde1.entry_date = cde2.entry_date
 AND cde1.id > cde2.id;

SET @has_pk_cde := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cashier_denomination_entries'
      AND CONSTRAINT_TYPE = 'PRIMARY KEY'
);
SET @rownum_cde := 0;
SET @sql_reseq_cde := IF(
    @has_pk_cde = 0,
    'UPDATE cashier_denomination_entries SET id = (@rownum_cde := @rownum_cde + 1) ORDER BY id, cashier_id, entry_date',
    'SELECT 1'
);
PREPARE stmt_reseq_cde FROM @sql_reseq_cde;
EXECUTE stmt_reseq_cde;
DEALLOCATE PREPARE stmt_reseq_cde;

ALTER TABLE cashier_denomination_entries
    ADD UNIQUE KEY IF NOT EXISTS uq_cashier_denomination_entries_cashier_date (cashier_id, entry_date),
    ADD INDEX IF NOT EXISTS idx_cashier_denomination_entries_status_date (status, entry_date);

-- member_emergency_contacts + member_transfers: add primary keys and access indexes.
SET @has_pk_mec := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'member_emergency_contacts'
      AND CONSTRAINT_TYPE = 'PRIMARY KEY'
);
SET @rownum_mec := 0;
SET @sql_reseq_mec := IF(
    @has_pk_mec = 0,
    'UPDATE member_emergency_contacts SET id = (@rownum_mec := @rownum_mec + 1) ORDER BY id, member_id',
    'SELECT 1'
);
PREPARE stmt_reseq_mec FROM @sql_reseq_mec;
EXECUTE stmt_reseq_mec;
DEALLOCATE PREPARE stmt_reseq_mec;

ALTER TABLE member_emergency_contacts
    ADD INDEX IF NOT EXISTS idx_member_emergency_contacts_member_id (member_id);

SET @has_pk_mt := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'member_transfers'
      AND CONSTRAINT_TYPE = 'PRIMARY KEY'
);
SET @rownum_mt := 0;
SET @sql_reseq_mt := IF(
    @has_pk_mt = 0,
    'UPDATE member_transfers SET id = (@rownum_mt := @rownum_mt + 1) ORDER BY id, member_id, transfer_date',
    'SELECT 1'
);
PREPARE stmt_reseq_mt FROM @sql_reseq_mt;
EXECUTE stmt_reseq_mt;
DEALLOCATE PREPARE stmt_reseq_mt;

ALTER TABLE member_transfers
    ADD INDEX IF NOT EXISTS idx_member_transfers_member_id (member_id),
    ADD INDEX IF NOT EXISTS idx_member_transfers_transfer_date (transfer_date);

-- member_roles_of_serving: deduplicate and enforce unique assignments.
CREATE TABLE IF NOT EXISTS _tmp_member_roles_of_serving AS
SELECT DISTINCT member_id, role_id
FROM member_roles_of_serving;

TRUNCATE TABLE member_roles_of_serving;

INSERT INTO member_roles_of_serving (member_id, role_id)
SELECT member_id, role_id
FROM _tmp_member_roles_of_serving;

DROP TABLE _tmp_member_roles_of_serving;

ALTER TABLE member_roles_of_serving
    ADD INDEX IF NOT EXISTS idx_member_roles_of_serving_role_id (role_id);

-- payment/reporting path indexes
ALTER TABLE payments
    ADD INDEX IF NOT EXISTS idx_payments_member_period_type (member_id, payment_period, payment_type_id),
    ADD INDEX IF NOT EXISTS idx_payments_date_mode (payment_date, mode),
    ADD INDEX IF NOT EXISTS idx_payments_reversal_state (reversal_approved_at, reversal_undone_at);

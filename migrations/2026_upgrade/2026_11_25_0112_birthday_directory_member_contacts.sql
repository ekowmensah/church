-- 2026_11_25_0112_birthday_directory_member_contacts.sql
-- Purpose: record deployment of member contact visibility in the scoped
-- Birthday Directory and dashboard birthday summary. Run Phase 0111 first
-- and deploy the matching PHP files.

INSERT INTO schema_migrations
    (migration_key, migration_name, checksum_sha256, executed_by, execution_time_ms,
     status, rollback_script, notes)
VALUES
    ('2026_11_25_0112_birthday_directory_member_contacts',
     'birthday_directory_member_contacts', NULL, CURRENT_USER(), NULL, 'completed',
     '2026_11_25_0112_birthday_directory_member_contacts.rollback.sql',
     'Permission-scoped Birthday Directory and dashboard cards display the member phone number as a click-to-call contact and retain a clear empty state when no number is recorded.')
ON DUPLICATE KEY UPDATE migration_name = VALUES(migration_name), status = 'completed',
    rollback_script = VALUES(rollback_script), notes = VALUES(notes);

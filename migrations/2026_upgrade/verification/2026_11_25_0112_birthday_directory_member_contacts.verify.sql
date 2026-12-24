-- Phase 0112 is a code deployment marker. Confirm it after the updated
-- Birthday Directory and dashboard are deployed.
SELECT migration_key, migration_name, status, rollback_script, notes
FROM schema_migrations
WHERE migration_key = '2026_11_25_0112_birthday_directory_member_contacts';

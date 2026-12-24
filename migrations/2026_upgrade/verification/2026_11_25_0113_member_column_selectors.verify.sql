-- Phase 0113 is a coordinated code deployment marker. Confirm it after the
-- shared layout, member pages and export controller are deployed.
SELECT migration_key, migration_name, status, rollback_script, notes
FROM schema_migrations
WHERE migration_key = '2026_11_25_0113_member_column_selectors';

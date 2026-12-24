-- 2026_11_25_0113_member_column_selectors.sql
-- Purpose: record deployment of persistent column selectors for Member List
-- and Membership Report. Run Phase 0112 first and deploy the matching
-- layout, PHP and JavaScript files together.

INSERT INTO schema_migrations
    (migration_key, migration_name, checksum_sha256, executed_by, execution_time_ms,
     status, rollback_script, notes)
VALUES
    ('2026_11_25_0113_member_column_selectors',
     'member_column_selectors', NULL, CURRENT_USER(), NULL, 'completed',
     '2026_11_25_0113_member_column_selectors.rollback.sql',
     'Member List and Membership Report expose persistent local column selectors while retaining server pagination and visible-column filtered exports.')
ON DUPLICATE KEY UPDATE migration_name = VALUES(migration_name), status = 'completed',
    rollback_script = VALUES(rollback_script), notes = VALUES(notes);

-- 2026_11_25_0114_member_portal_online_payment_integrity.sql
-- Purpose: record deployment of race-safe, member-linked online checkout
-- capture, verified return reconciliation and visible gateway activity.
-- Run Phase 0113 first and deploy the matching PHP/config files together.

INSERT INTO schema_migrations
    (migration_key, migration_name, checksum_sha256, executed_by, execution_time_ms,
     status, rollback_script, notes)
VALUES
    ('2026_11_25_0114_member_portal_online_payment_integrity',
     'member_portal_online_payment_integrity', NULL, CURRENT_USER(), NULL, 'completed',
     '2026_11_25_0114_member_portal_online_payment_integrity.rollback.sql',
     'Member portal checkouts persist the authenticated beneficiary and allocation baseline before gateway initialization; callbacks accept supported Hubtel payload shapes, verified posts remain idempotent, and unposted gateway activity is visible without entering statement totals.')
ON DUPLICATE KEY UPDATE migration_name = VALUES(migration_name), status = 'completed',
    rollback_script = VALUES(rollback_script), notes = VALUES(notes);


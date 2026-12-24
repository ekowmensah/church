-- Code-only rollback marker. Re-deploy the pre-0113 layout, member pages and
-- export controller before recording this rollback.
UPDATE schema_migrations
SET status = 'rolled_back',
    notes = CONCAT(COALESCE(notes, ''),
        ' Code rollback recorded; no member or report data was removed.')
WHERE migration_key = '2026_11_25_0113_member_column_selectors';

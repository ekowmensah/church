-- Code-only rollback marker. Re-deploy the pre-0112 Birthday Directory and
-- dashboard before recording this rollback.
UPDATE schema_migrations
SET status = 'rolled_back',
    notes = CONCAT(COALESCE(notes, ''),
        ' Code rollback recorded; no member contact data was removed.')
WHERE migration_key = '2026_11_25_0112_birthday_directory_member_contacts';

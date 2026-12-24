-- Code-only rollback marker. Retain any cheque face-value evidence already
-- recorded instead of deleting financial evidence during a code rollback.
UPDATE schema_migrations
SET status = 'rolled_back',
    notes = CONCAT(COALESCE(notes, ''),
        ' Code rollback recorded; cheque amount evidence column and values were retained.')
WHERE migration_key = '2026_11_25_0115_cheque_amount_evidence';
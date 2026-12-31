ALTER TABLE church_officers
    ADD COLUMN singleton_position VARCHAR(150) GENERATED ALWAYS AS (
        CASE WHEN LOWER(TRIM(position_title)) IN (
            'superintendent minister', 'administrator', 'charity funds stewards',
            'society lay council chairman', 'chapel steward'
        ) THEN LOWER(TRIM(position_title)) ELSE NULL END
    ) STORED,
    ADD UNIQUE KEY uq_church_singleton_position (church_id, singleton_position);

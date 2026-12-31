ALTER TABLE payment_analyses
    DROP INDEX unique_analysis,
    ADD COLUMN cheque_guard TINYINT GENERATED ALWAYS AS (CASE WHEN payment_mode = 'cheque' THEN 1 ELSE NULL END) STORED,
    ADD COLUMN submission_token CHAR(32) NULL,
    ADD UNIQUE KEY uq_payment_analysis_cheque (analysis_date, created_by, cheque_guard),
    ADD UNIQUE KEY uq_payment_analysis_submission_token (submission_token);

-- Phase 0114 is a coordinated code deployment marker.
SELECT 'phase_0114_marker' AS check_name,
       IF(COUNT(*) = 1, 'PASS', 'FAIL') AS result,
       COUNT(*) AS observed
FROM schema_migrations
WHERE migration_key = '2026_11_25_0114_member_portal_online_payment_integrity'
  AND status = 'completed';

-- Approved online intents must have ledger rows linked by their immutable
-- client reference. Any result here requires Gateway Integrity review.
SELECT intent.id, intent.client_reference, intent.member_id,
       intent.status, intent.approval_status
FROM payment_intents intent
WHERE intent.payment_source IN ('online_checkout', 'paystack')
  AND intent.approval_status = 'approved'
  AND NOT EXISTS (
      SELECT 1 FROM payments payment
      WHERE payment.client_reference = intent.client_reference
  )
ORDER BY intent.id;


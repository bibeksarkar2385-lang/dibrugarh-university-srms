-- SRMS migration 006: reconcile authoritative hostel categories.
-- Existing hostel IDs are preserved.

UPDATE hostels
SET hostel_type = 'GIRLS'
WHERE hostel_id = 18
  AND hostel_code = 'NRSGH'
  AND hostel_name = 'NEW RESEARCH SCHOLARS GIRLS HOSTEL';

INSERT INTO audit_logs
(user_id, action, module, table_name, record_id, old_values, new_values, ip_address)
SELECT
    2,
    'HOSTEL_CATEGORY_RECONCILIATION',
    'DATABASE',
    'hostels',
    18,
    JSON_OBJECT('hostel_type', 'MIXED'),
    JSON_OBJECT('hostel_type', 'GIRLS'),
    '127.0.0.1'
WHERE EXISTS (
    SELECT 1 FROM hostels
    WHERE hostel_id = 18
      AND hostel_code = 'NRSGH'
      AND hostel_type = 'GIRLS'
);

INSERT INTO schema_migrations (version, description)
VALUES (
    '006_hostel_category_reconciliation',
    'Reclassified New Research Scholars Girls Hostel as an authoritative girls hostel'
);

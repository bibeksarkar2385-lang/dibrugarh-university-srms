-- Preserve a distinct rejection outcome in admission and allocation histories.
ALTER TABLE student_admission_history
    MODIFY COLUMN event_type ENUM('ADMISSION_CREATED','REGISTRATION_UPDATED','ADMISSION_REJECTED') NOT NULL;

ALTER TABLE admission_allocation_exceptions
    MODIFY COLUMN status ENUM('PENDING','RESOLVED','CANCELLED') NOT NULL DEFAULT 'PENDING';

INSERT INTO schema_migrations (version, description)
VALUES (
    '012_warden_admission_rejection',
    'Warden admission rejection history, allocation exception cancellation, and quota release'
);

-- Add explicit admission outcomes and workflow history for the connected
-- HOD submission, Warden verification, and Warden allocation process.
ALTER TABLE student_admissions
    MODIFY COLUMN admission_status ENUM('PROVISIONAL','CONFIRMED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PROVISIONAL',
    MODIFY COLUMN verification_status ENUM('PENDING','RETURNED','VERIFIED','REJECTED') NOT NULL DEFAULT 'PENDING';

ALTER TABLE student_admission_history
    MODIFY COLUMN event_type ENUM(
        'ADMISSION_CREATED',
        'REGISTRATION_UPDATED',
        'ADMISSION_REJECTED',
        'ADMISSION_ACCEPTED',
        'ADMISSION_RETURNED',
        'ROOM_ALLOCATED'
    ) NOT NULL;

INSERT INTO schema_migrations (version, description)
VALUES (
    '013_connected_admission_workflow',
    'Explicit admission rejection and committed Warden acceptance and allocation history'
);

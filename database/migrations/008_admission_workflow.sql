-- Additive SRMS admissions workflow migration.
-- The live project has no department/hostel quota table. The current approved
-- logical hostel choices are MAHCN, PNGBCN and JCN in backend/config/demo_scope.php.
-- This migration maps every active department to those choices. Each department
-- quota is capped at the real allocatable room capacity of that logical hostel;
-- the room lock and occupancy checks remain the final protection against
-- overlapping departmental quotas consuming more beds than the physical stock.

CREATE TABLE department_hostel_quotas (
    quota_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_id BIGINT UNSIGNED NOT NULL,
    hostel_code VARCHAR(30) NOT NULL,
    quota_limit INT UNSIGNED NOT NULL DEFAULT 0,
    reserved_seats INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('APPROVED','INACTIVE') NOT NULL DEFAULT 'APPROVED',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (quota_id),
    UNIQUE KEY uq_department_hostel_quota (department_id, hostel_code),
    CONSTRAINT fk_department_hostel_quota_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id),
    CONSTRAINT chk_department_hostel_quota_reservations
        CHECK (reserved_seats <= quota_limit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO department_hostel_quotas (department_id, hostel_code, quota_limit)
SELECT department.department_id, hostel_quota.hostel_code, hostel_quota.quota_limit
FROM departments department
CROSS JOIN (
    SELECT 'MAHCN' AS hostel_code, COALESCE(SUM(room.capacity), 0) AS quota_limit
    FROM hostels hostel
    LEFT JOIN blocks block ON block.hostel_id = hostel.hostel_id AND block.status = 'ACTIVE'
    LEFT JOIN floors floor ON floor.block_id = block.block_id AND floor.status = 'ACTIVE'
    LEFT JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = 'AVAILABLE'
    WHERE hostel.status = 'ACTIVE' AND hostel.hostel_code = 'MAHCN'
    UNION ALL
    SELECT 'PNGBCN', COALESCE(SUM(room.capacity), 0)
    FROM hostels hostel
    LEFT JOIN blocks block ON block.hostel_id = hostel.hostel_id AND block.status = 'ACTIVE'
    LEFT JOIN floors floor ON floor.block_id = block.block_id AND floor.status = 'ACTIVE'
    LEFT JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = 'AVAILABLE'
    WHERE hostel.status = 'ACTIVE' AND hostel.hostel_code LIKE 'PNGBCN-%'
    UNION ALL
    SELECT 'JCN', COALESCE(SUM(room.capacity), 0)
    FROM hostels hostel
    LEFT JOIN blocks block ON block.hostel_id = hostel.hostel_id AND block.status = 'ACTIVE'
    LEFT JOIN floors floor ON floor.block_id = block.block_id AND floor.status = 'ACTIVE'
    LEFT JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = 'AVAILABLE'
    WHERE hostel.status = 'ACTIVE' AND hostel.hostel_code = 'JCN'
) hostel_quota
WHERE department.status = 'ACTIVE';

UPDATE department_hostel_quotas quota
LEFT JOIN (
    SELECT program.department_id,
           CASE
               WHEN hostel.hostel_code = 'MAHCN' THEN 'MAHCN'
               WHEN hostel.hostel_code = 'JCN' THEN 'JCN'
               WHEN hostel.hostel_code LIKE 'PNGBCN-%' THEN 'PNGBCN'
           END AS hostel_code,
           COUNT(DISTINCT student.student_id) AS occupied_seats
    FROM room_allocations allocation
    INNER JOIN students student ON student.student_id = allocation.student_id
    INNER JOIN programs program ON program.program_id = student.program_id
    INNER JOIN hostels hostel ON hostel.hostel_id = allocation.hostel_id
    WHERE allocation.allocation_status = 'ACTIVE'
      AND allocation.allocation_start_date <= CURRENT_DATE
      AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
      AND (hostel.hostel_code IN ('MAHCN', 'JCN') OR hostel.hostel_code LIKE 'PNGBCN-%')
    GROUP BY program.department_id, hostel_code
) occupancy ON occupancy.department_id = quota.department_id
           AND occupancy.hostel_code = quota.hostel_code
SET quota.reserved_seats = LEAST(quota.quota_limit, COALESCE(occupancy.occupied_seats, 0));

ALTER TABLE student_admissions
    ADD COLUMN verification_status ENUM('PENDING','RETURNED','VERIFIED') NOT NULL DEFAULT 'PENDING' AFTER registration_status,
    ADD COLUMN verification_reason VARCHAR(1000) NULL AFTER verification_status,
    ADD COLUMN verified_by BIGINT UNSIGNED NULL AFTER verification_reason,
    ADD COLUMN verified_at DATETIME NULL AFTER verified_by,
    ADD COLUMN allocation_status ENUM('PENDING','ALLOCATED','EXCEPTION') NOT NULL DEFAULT 'PENDING' AFTER verified_at,
    ADD COLUMN allocation_exception_reason VARCHAR(1000) NULL AFTER allocation_status,
    ADD KEY idx_student_admissions_workflow (verification_status, allocation_status),
    ADD CONSTRAINT fk_student_admissions_verified_by
        FOREIGN KEY (verified_by) REFERENCES users (user_id);

ALTER TABLE room_allocations
    ADD COLUMN bed_number INT UNSIGNED NULL AFTER room_id,
    ADD KEY idx_room_allocations_room_bed (room_id, bed_number, allocation_status);

UPDATE room_allocations allocation
INNER JOIN (
    SELECT allocation_id,
           ROW_NUMBER() OVER (PARTITION BY room_id ORDER BY allocation_id) AS bed_number
    FROM room_allocations
    WHERE allocation_status = 'ACTIVE'
      AND allocation_start_date <= CURRENT_DATE
      AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
) active_beds ON active_beds.allocation_id = allocation.allocation_id
SET allocation.bed_number = active_beds.bed_number
WHERE allocation.bed_number IS NULL;

CREATE TABLE admission_documents (
    document_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admission_id BIGINT UNSIGNED NOT NULL,
    document_type VARCHAR(100) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_key CHAR(64) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    review_status ENUM('PENDING','VERIFIED','RETURNED') NOT NULL DEFAULT 'PENDING',
    review_reason VARCHAR(1000) NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (document_id),
    UNIQUE KEY uq_admission_document_storage_key (storage_key),
    KEY idx_admission_documents_review (admission_id, review_status),
    CONSTRAINT fk_admission_documents_admission
        FOREIGN KEY (admission_id) REFERENCES student_admissions (admission_id),
    CONSTRAINT fk_admission_documents_uploader
        FOREIGN KEY (uploaded_by) REFERENCES users (user_id),
    CONSTRAINT fk_admission_documents_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE admission_allocation_exceptions (
    exception_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admission_id BIGINT UNSIGNED NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    hostel_code VARCHAR(30) NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('PENDING','RESOLVED') NOT NULL DEFAULT 'PENDING',
    allocation_id BIGINT UNSIGNED NULL,
    resolved_by BIGINT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (exception_id),
    UNIQUE KEY uq_admission_allocation_exception (admission_id),
    KEY idx_admission_exception_status (status, hostel_code),
    CONSTRAINT fk_admission_exception_admission
        FOREIGN KEY (admission_id) REFERENCES student_admissions (admission_id),
    CONSTRAINT fk_admission_exception_application
        FOREIGN KEY (application_id) REFERENCES hostel_applications (application_id),
    CONSTRAINT fk_admission_exception_student
        FOREIGN KEY (student_id) REFERENCES students (student_id),
    CONSTRAINT fk_admission_exception_allocation
        FOREIGN KEY (allocation_id) REFERENCES room_allocations (allocation_id),
    CONSTRAINT fk_admission_exception_resolver
        FOREIGN KEY (resolved_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO schema_migrations (version, description)
VALUES (
    '008_admission_workflow',
    'Department hostel quota mapping, admissions verification, private documents, bed slots and allocation exceptions'
);

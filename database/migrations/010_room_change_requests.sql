-- Add a scoped Parent/Student request queue tied to existing room history.
CREATE TABLE room_change_requests (
    request_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    current_allocation_id BIGINT UNSIGNED NOT NULL,
    source_hostel_id BIGINT UNSIGNED NOT NULL,
    requested_room_id BIGINT UNSIGNED NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('PENDING','COMPLETED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
    requested_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    decision_reason VARCHAR(1000) NULL,
    resulting_allocation_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (request_id),
    KEY idx_room_change_scope_status (source_hostel_id, status, created_at),
    KEY idx_room_change_student_status (student_id, status, created_at),
    CONSTRAINT fk_room_change_student
        FOREIGN KEY (student_id) REFERENCES students (student_id),
    CONSTRAINT fk_room_change_current_allocation
        FOREIGN KEY (current_allocation_id) REFERENCES room_allocations (allocation_id),
    CONSTRAINT fk_room_change_source_hostel
        FOREIGN KEY (source_hostel_id) REFERENCES hostels (hostel_id),
    CONSTRAINT fk_room_change_requested_room
        FOREIGN KEY (requested_room_id) REFERENCES rooms (room_id),
    CONSTRAINT fk_room_change_requester
        FOREIGN KEY (requested_by) REFERENCES users (user_id),
    CONSTRAINT fk_room_change_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users (user_id),
    CONSTRAINT fk_room_change_result_allocation
        FOREIGN KEY (resulting_allocation_id) REFERENCES room_allocations (allocation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO schema_migrations (version, description)
VALUES (
    '010_room_change_requests',
    'Parent/Student room-change request queue with Warden decisions and allocation history'
);

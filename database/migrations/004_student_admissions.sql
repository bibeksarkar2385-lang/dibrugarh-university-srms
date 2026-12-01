-- SRMS migration 004: provisional university admissions and registration updates.
-- Apply only after creating and verifying a current database backup.

ALTER TABLE students
    MODIFY COLUMN registration_no VARCHAR(50) NULL,
    ADD UNIQUE KEY uq_students_roll_no (roll_no);

CREATE TABLE admission_sequences (
    admission_year SMALLINT UNSIGNED NOT NULL,
    program_code VARCHAR(30) NOT NULL,
    last_serial INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (admission_year, program_code),
    CONSTRAINT fk_admission_sequences_program
        FOREIGN KEY (program_code) REFERENCES programs (program_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE student_admissions (
    admission_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    admission_year SMALLINT UNSIGNED NOT NULL,
    program_code VARCHAR(30) NOT NULL,
    serial_number INT UNSIGNED NOT NULL,
    admission_code VARCHAR(45) NOT NULL,
    full_name VARCHAR(200) NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    semester_number SMALLINT UNSIGNED NOT NULL,
    student_email VARCHAR(150) NOT NULL,
    student_phone VARCHAR(20) NOT NULL,
    parent_name VARCHAR(200) NOT NULL,
    parent_phone VARCHAR(30) NOT NULL,
    hostel_code VARCHAR(30) NOT NULL,
    admission_information TEXT NULL,
    admission_status ENUM('PROVISIONAL','CONFIRMED','CANCELLED') NOT NULL DEFAULT 'PROVISIONAL',
    registration_status ENUM('PENDING','COMPLETED') NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by BIGINT UNSIGNED NOT NULL,
    registration_updated_at DATETIME NULL,
    updated_by BIGINT UNSIGNED NULL,
    PRIMARY KEY (admission_id),
    UNIQUE KEY uq_student_admissions_student (student_id),
    UNIQUE KEY uq_student_admissions_code (admission_code),
    UNIQUE KEY uq_student_admissions_serial (admission_year, program_code, serial_number),
    UNIQUE KEY uq_student_admissions_email (student_email),
    KEY idx_student_admissions_hostel (hostel_code, admission_status),
    CONSTRAINT fk_student_admissions_student
        FOREIGN KEY (student_id) REFERENCES students (student_id),
    CONSTRAINT fk_student_admissions_program
        FOREIGN KEY (program_code) REFERENCES programs (program_code),
    CONSTRAINT fk_student_admissions_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id),
    CONSTRAINT fk_student_admissions_creator
        FOREIGN KEY (created_by) REFERENCES users (user_id),
    CONSTRAINT fk_student_admissions_updater
        FOREIGN KEY (updated_by) REFERENCES users (user_id),
    CONSTRAINT chk_student_admissions_year CHECK (admission_year >= 2000),
    CONSTRAINT chk_student_admissions_semester CHECK (semester_number BETWEEN 1 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE student_admission_history (
    history_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admission_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('ADMISSION_CREATED','REGISTRATION_UPDATED') NOT NULL,
    details JSON NOT NULL,
    performed_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_student_admission_history (admission_id, created_at),
    CONSTRAINT fk_student_admission_history_admission
        FOREIGN KEY (admission_id) REFERENCES student_admissions (admission_id),
    CONSTRAINT fk_student_admission_history_user
        FOREIGN KEY (performed_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO schema_migrations (version, description)
VALUES (
    '004_student_admissions',
    'Provisional admission codes, hostel-scoped admission records, and later registration updates'
);

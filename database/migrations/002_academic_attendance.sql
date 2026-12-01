-- =============================================================================
-- Migration 002: Academic Attendance System
-- Date: 2026-11-17
-- Description: Creates tables for paper-code-based, cross-department attendance
-- Backup: database/backups/pre_attendance_backup_20261117.sql
-- =============================================================================

-- -------------------------------------------------------------------------
-- 1. Seed academic_semesters (currently 0 rows)
-- -------------------------------------------------------------------------
INSERT INTO academic_semesters (semester_number, academic_year, start_date, end_date, status)
VALUES
    (1, '2026-2027', '2026-07-01', '2026-12-31', 'ACTIVE'),
    (2, '2026-2027', '2027-01-01', '2027-06-30', 'UPCOMING'),
    (1, '2025-2026', '2025-07-01', '2025-12-31', 'COMPLETED'),
    (2, '2025-2026', '2026-01-01', '2026-06-30', 'COMPLETED');

-- -------------------------------------------------------------------------
-- 2. papers – Paper/Course master table
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS papers (
    paper_id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    paper_code      VARCHAR(30)     NOT NULL,
    paper_title     VARCHAR(200)    NOT NULL,
    department_id   BIGINT UNSIGNED NOT NULL          COMMENT 'Owning department',
    program_id      BIGINT UNSIGNED NOT NULL          COMMENT 'Programme this paper belongs to',
    semester_number INT             NOT NULL,
    academic_session VARCHAR(20)    NOT NULL           COMMENT 'e.g. 2026-2027',
    paper_type      ENUM('CORE','ELECTIVE','GE','SEC','DSE','AECC','OPEN','OTHER')
                                    NOT NULL DEFAULT 'CORE',
    credits         DECIMAL(3,1)    NOT NULL DEFAULT 4.0,
    status          ENUM('ACTIVE','INACTIVE')
                                    NOT NULL DEFAULT 'ACTIVE',
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (paper_id),
    UNIQUE KEY uq_paper_code_session (paper_code, academic_session),
    KEY idx_papers_dept (department_id),
    KEY idx_papers_program (program_id),
    CONSTRAINT fk_papers_department FOREIGN KEY (department_id)
        REFERENCES departments (department_id),
    CONSTRAINT fk_papers_program FOREIGN KEY (program_id)
        REFERENCES programs (program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 3. paper_enrolments – Student ↔ Paper relationship
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS paper_enrolments (
    enrolment_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id      BIGINT UNSIGNED NOT NULL,
    paper_id        BIGINT UNSIGNED NOT NULL,
    academic_session VARCHAR(20)    NOT NULL,
    program_id      BIGINT UNSIGNED NOT NULL,
    semester_number INT             NOT NULL,
    status          ENUM('ACTIVE','DROPPED','COMPLETED')
                                    NOT NULL DEFAULT 'ACTIVE',
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (enrolment_id),
    UNIQUE KEY uq_student_paper_session (student_id, paper_id, academic_session),
    KEY idx_pe_paper (paper_id),
    KEY idx_pe_program (program_id),
    CONSTRAINT fk_pe_student FOREIGN KEY (student_id)
        REFERENCES students (student_id),
    CONSTRAINT fk_pe_paper FOREIGN KEY (paper_id)
        REFERENCES papers (paper_id),
    CONSTRAINT fk_pe_program FOREIGN KEY (program_id)
        REFERENCES programs (program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 4. teaching_assignments – Faculty ↔ Paper with cross-dept support
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS teaching_assignments (
    assignment_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id            BIGINT UNSIGNED NOT NULL          COMMENT 'From staff_profiles',
    paper_id            BIGINT UNSIGNED NOT NULL,
    teaching_department_id BIGINT UNSIGNED NOT NULL       COMMENT 'Department where this paper is taught (may differ from staff home dept)',
    academic_session    VARCHAR(20)     NOT NULL,
    program_id          BIGINT UNSIGNED NOT NULL,
    semester_number     INT             NOT NULL,
    assigned_by         BIGINT UNSIGNED DEFAULT NULL      COMMENT 'user_id of admin/HOD who made the assignment',
    status              ENUM('ACTIVE','INACTIVE','COMPLETED')
                                        NOT NULL DEFAULT 'ACTIVE',
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (assignment_id),
    UNIQUE KEY uq_staff_paper_session (staff_id, paper_id, academic_session),
    KEY idx_ta_paper (paper_id),
    KEY idx_ta_dept (teaching_department_id),
    CONSTRAINT fk_ta_staff FOREIGN KEY (staff_id)
        REFERENCES staff_profiles (staff_id),
    CONSTRAINT fk_ta_paper FOREIGN KEY (paper_id)
        REFERENCES papers (paper_id),
    CONSTRAINT fk_ta_dept FOREIGN KEY (teaching_department_id)
        REFERENCES departments (department_id),
    CONSTRAINT fk_ta_program FOREIGN KEY (program_id)
        REFERENCES programs (program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 5. class_sessions – Individual class/lecture sessions
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS class_sessions (
    session_id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    assignment_id       BIGINT UNSIGNED NOT NULL,
    paper_id            BIGINT UNSIGNED NOT NULL,
    session_date        DATE            NOT NULL,
    start_time          TIME            NOT NULL,
    end_time            TIME            NOT NULL,
    location            VARCHAR(150)    DEFAULT NULL,
    class_type          ENUM('LECTURE','TUTORIAL','PRACTICAL','OTHER')
                                        NOT NULL DEFAULT 'LECTURE',
    status              ENUM('SCHEDULED','IN_PROGRESS','COMPLETED','CANCELLED')
                                        NOT NULL DEFAULT 'SCHEDULED',
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (session_id),
    KEY idx_cs_assignment (assignment_id),
    KEY idx_cs_paper_date (paper_id, session_date),
    CONSTRAINT fk_cs_assignment FOREIGN KEY (assignment_id)
        REFERENCES teaching_assignments (assignment_id),
    CONSTRAINT fk_cs_paper FOREIGN KEY (paper_id)
        REFERENCES papers (paper_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 6. class_attendance – Per-student attendance per class session
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS class_attendance (
    attendance_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id          BIGINT UNSIGNED NOT NULL,
    student_id          BIGINT UNSIGNED NOT NULL,
    attendance_status   ENUM('PRESENT','ABSENT','LATE','EXCUSED')
                                        NOT NULL DEFAULT 'ABSENT',
    marked_by           BIGINT UNSIGNED DEFAULT NULL     COMMENT 'user_id of faculty who marked',
    remarks             VARCHAR(500)    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (attendance_id),
    UNIQUE KEY uq_session_student (session_id, student_id),
    KEY idx_ca_student (student_id),
    CONSTRAINT fk_ca_session FOREIGN KEY (session_id)
        REFERENCES class_sessions (session_id),
    CONSTRAINT fk_ca_student FOREIGN KEY (student_id)
        REFERENCES students (student_id),
    CONSTRAINT fk_ca_marker FOREIGN KEY (marked_by)
        REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 7. Seed staff_profiles for FACULTY and HOD demo accounts
--    user_id 13 = faculty.demo@dibru.ac.in (FACULTY role)
--    user_id 14 = hod.demo@dibru.ac.in (HOD role)
-- -------------------------------------------------------------------------
INSERT INTO staff_profiles (user_id, employee_code, first_name, last_name, designation, joining_date, status)
VALUES
    (13, 'FAC-CCSA01', 'Ankur', 'Borah', 'Assistant Professor', '2024-08-01', 'ACTIVE'),
    (14, 'HOD-SOC01', 'Manash', 'Hazarika', 'Professor & HOD', '2020-01-15', 'ACTIVE');

-- -------------------------------------------------------------------------
-- 8. Seed sample papers for cross-department testing
--    dept 3 = CCA (Centre for Computer Science and Applications)
--    dept 1 = CS (Computer Science)
--    Program 1 = MCA (dept 3), Program 2 = BSC-CS (dept 1)
--    We also need a Sociology-like department for cross-dept testing
-- -------------------------------------------------------------------------

-- Find or use existing departments:
--   dept 3 = CCA/CCSA
--   For Sociology, check what's available. Using an existing humanities dept.
--   dept 5 = Centre for Social Work Studies (close to Sociology for testing)

-- Papers for MCA programme (dept 3, program 1)
INSERT INTO papers (paper_code, paper_title, department_id, program_id, semester_number, academic_session, paper_type, credits)
VALUES
    ('MCA-101', 'Discrete Mathematics', 3, 1, 1, '2026-2027', 'CORE', 4.0),
    ('MCA-102', 'Programming with Java', 3, 1, 1, '2026-2027', 'CORE', 4.0),
    ('MCA-103', 'Computer Organization', 3, 1, 1, '2026-2027', 'CORE', 4.0);

-- Papers for BSC-CS programme (dept 1, program 2)
INSERT INTO papers (paper_code, paper_title, department_id, program_id, semester_number, academic_session, paper_type, credits)
VALUES
    ('CS-101', 'Introduction to Computer Science', 1, 2, 1, '2026-2027', 'CORE', 4.0),
    ('CS-102', 'Data Structures', 1, 2, 1, '2026-2027', 'CORE', 4.0);

-- A paper in Social Work dept (dept 5, program for Centre for Social Work Studies)
-- Using program_id from an appropriate social work program
INSERT INTO papers (paper_code, paper_title, department_id, program_id, semester_number, academic_session, paper_type, credits)
VALUES
    ('SW-101', 'Introduction to Social Work', 5, 3, 1, '2026-2027', 'CORE', 4.0);

-- -------------------------------------------------------------------------
-- 9. Seed paper enrolments for existing 3 students (all in MCA, program_id=1)
-- -------------------------------------------------------------------------
INSERT INTO paper_enrolments (student_id, paper_id, academic_session, program_id, semester_number)
VALUES
    -- Student 1 (Arjun Das, MCA) enrolled in MCA papers
    (1, 1, '2026-2027', 1, 1),  -- MCA-101
    (1, 2, '2026-2027', 1, 1),  -- MCA-102
    (1, 3, '2026-2027', 1, 1),  -- MCA-103
    -- Student 2 (Rahul Sharma, MCA) enrolled in MCA papers
    (2, 1, '2026-2027', 1, 1),  -- MCA-101
    (2, 2, '2026-2027', 1, 1),  -- MCA-102
    (2, 3, '2026-2027', 1, 1),  -- MCA-103
    -- Student 3 (Priya Das, MCA) enrolled in MCA papers
    (3, 1, '2026-2027', 1, 1),  -- MCA-101
    (3, 2, '2026-2027', 1, 1),  -- MCA-102
    (3, 3, '2026-2027', 1, 1);  -- MCA-103

-- -------------------------------------------------------------------------
-- 10. Seed teaching assignments
--     staff_id 3 = FAC-CCSA01 (Ankur Borah, CCSA faculty, home dept CCA=3)
--     staff_id 4 = HOD-SOC01  (Manash Hazarika, Sociology/Social Work HOD)
--
--     Cross-department scenario:
--     - CCSA faculty teaching MCA-101 in CCA dept (home dept assignment)
--     - CCSA faculty teaching SW-101 in Social Work dept (cross-dept!)
--     - Social Work HOD teaching MCA-102 in CCA dept (cross-dept!)
-- -------------------------------------------------------------------------
INSERT INTO teaching_assignments (staff_id, paper_id, teaching_department_id, academic_session, program_id, semester_number, assigned_by)
VALUES
    -- CCSA faculty teaches MCA-101 in their home dept (CCA, dept 3)
    (3, 1, 3, '2026-2027', 1, 1, 1),
    -- CCSA faculty teaches SW-101 in Social Work dept (dept 5) — CROSS-DEPT!
    (3, 6, 5, '2026-2027', 3, 1, 1),
    -- Social Work HOD teaches MCA-102 in CCA dept (dept 3) — CROSS-DEPT!
    (4, 2, 3, '2026-2027', 1, 1, 1),
    -- Social Work HOD teaches MCA-103 in CCA dept (dept 3) — CROSS-DEPT!
    (4, 3, 3, '2026-2027', 1, 1, 1);

-- -------------------------------------------------------------------------
-- 11. Record this migration
-- -------------------------------------------------------------------------
INSERT INTO schema_migrations (version, description, applied_at)
VALUES ('002', 'Academic attendance system tables and seed data', NOW())
ON DUPLICATE KEY UPDATE applied_at = NOW();

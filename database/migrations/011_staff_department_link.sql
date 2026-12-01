-- Link staff profiles to their existing department records.
-- The nullable FK preserves all existing profiles and lets HR assign departments later.
ALTER TABLE staff_profiles
    ADD COLUMN department_id BIGINT UNSIGNED NULL AFTER employee_code,
    ADD INDEX idx_staff_profiles_department_id (department_id),
    ADD CONSTRAINT fk_staff_profiles_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL;

-- SRMS migration 005: reconcile the approved 39-entry department and centre master.
-- Preserve existing department IDs and historical relationships.

UPDATE departments
SET department_name = 'Department of Computer Science and Engineering (DUIET)',
    department_code = 'CSE_DUIET'
WHERE department_id = 16;

UPDATE departments
SET department_name = 'Department of Electronics and Communication Engineering (DUIET)',
    department_code = 'ECE_DUIET'
WHERE department_id = 19;

UPDATE departments
SET department_name = 'Department of Petroleum Engineering (DUIET)',
    department_code = 'PETROLEUM_ENG_DUIET'
WHERE department_id = 23;

UPDATE departments
SET department_name = 'Centre for Biotechnology and Bioinformatics',
    department_code = 'BT_BIOINFO'
WHERE department_id = 7;

UPDATE departments
SET department_name = 'Department of Mathematics',
    department_code = 'MATH'
WHERE department_id = 2;

UPDATE departments
SET status = 'INACTIVE'
WHERE department_id = 1
  AND department_name = 'Computer Science';

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 8, 'IMP_BODO', 'Department of Bodo', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Department of Bodo'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 9, 'IMP_MECH', 'Department of Mechanical Engineering', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Department of Mechanical Engineering'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 9, 'IMP_GEOGRAPHY', 'Department of Geography', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Department of Geography'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 9, 'IMP_STATISTICS', 'Department of Statistics', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Department of Statistics'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 9, 'IMP_ATMOSPHERIC', 'Centre for Atmospheric Studies', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Centre for Atmospheric Studies'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 8, 'IMP_DODE', 'Centre for Distance and Online Education', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Centre for Distance and Online Education'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 8, 'IMP_LIBRARY_INFO', 'Centre for Library and Information Science Studies', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Centre for Library and Information Science Studies'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 5, 'IMP_MANAGEMENT', 'Centre for Management Studies', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Centre for Management Studies'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 8, 'IMP_JOURNALISM', 'Centre for Studies in Journalism and Mass Communication', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Centre for Studies in Journalism and Mass Communication'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 8, 'IMP_LANGUAGES', 'Centre for Studies in Languages', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = 'Centre for Studies in Languages'
);

INSERT INTO departments (faculty_id, department_code, department_name, status)
SELECT 8, 'IMP_WOMENS_STUDIES', "UGC's Centre for Women's Studies", 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE department_name = "UGC's Centre for Women's Studies"
);

INSERT INTO schema_migrations (version, description)
VALUES (
    '005_department_master_reconciliation',
    'Reconciled the live department master against the approved 39-entry department and centre list'
);

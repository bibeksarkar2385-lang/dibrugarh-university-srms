-- Isolated presentation database. This script never selects or writes to the
-- production srms_hostel_management database.
CREATE DATABASE IF NOT EXISTS srms_demo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

GRANT SELECT, INSERT, UPDATE, DELETE ON srms_demo.* TO 'srms_app'@'localhost';

USE srms_demo;

CREATE TABLE IF NOT EXISTS demo_users (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  role_code ENUM('VC','HOD','WARDEN') NOT NULL,
  login_id VARCHAR(80) NOT NULL UNIQUE,
  display_name VARCHAR(150) NOT NULL,
  department_name VARCHAR(180) NULL,
  designation VARCHAR(80) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_hostels (
  hostel_code VARCHAR(20) NOT NULL PRIMARY KEY,
  hostel_name VARCHAR(180) NOT NULL,
  hostel_type ENUM('BOYS','GIRLS','MIXED') NOT NULL DEFAULT 'BOYS',
  is_assigned TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_warden_assignments (
  assignment_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  hostel_code VARCHAR(20) NOT NULL,
  UNIQUE KEY uq_demo_warden_hostel (user_id, hostel_code),
  CONSTRAINT fk_demo_assignment_user FOREIGN KEY (user_id) REFERENCES demo_users(user_id),
  CONSTRAINT fk_demo_assignment_hostel FOREIGN KEY (hostel_code) REFERENCES demo_hostels(hostel_code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_floors (
  floor_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  hostel_code VARCHAR(20) NOT NULL,
  floor_name VARCHAR(80) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_demo_floor (hostel_code, floor_name),
  CONSTRAINT fk_demo_floor_hostel FOREIGN KEY (hostel_code) REFERENCES demo_hostels(hostel_code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_rooms (
  room_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  floor_id INT UNSIGNED NOT NULL,
  room_number VARCHAR(30) NOT NULL,
  capacity SMALLINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_demo_room (floor_id, room_number),
  CONSTRAINT fk_demo_room_floor FOREIGN KEY (floor_id) REFERENCES demo_floors(floor_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_students (
  student_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admission_code VARCHAR(40) NOT NULL UNIQUE,
  full_name VARCHAR(150) NOT NULL,
  department_name VARCHAR(180) NOT NULL,
  programme_name VARCHAR(150) NOT NULL,
  contact_phone VARCHAR(30) NOT NULL,
  contact_email VARCHAR(150) NULL,
  parent_name VARCHAR(150) NOT NULL,
  parent_relationship VARCHAR(50) NOT NULL,
  parent_phone VARCHAR(30) NOT NULL,
  parent_email VARCHAR(150) NULL,
  hostel_code VARCHAR(20) NOT NULL,
  admission_status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  warden_status ENUM('PENDING','ACCEPTED','REJECTED') NOT NULL DEFAULT 'PENDING',
  rejection_reason VARCHAR(500) NULL,
  created_by_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_demo_student_name_unit (admission_code, hostel_code),
  CONSTRAINT fk_demo_student_hostel FOREIGN KEY (hostel_code) REFERENCES demo_hostels(hostel_code),
  CONSTRAINT fk_demo_student_creator FOREIGN KEY (created_by_user_id) REFERENCES demo_users(user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_beds (
  bed_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id INT UNSIGNED NOT NULL,
  bed_number SMALLINT UNSIGNED NOT NULL,
  status ENUM('AVAILABLE','OCCUPIED') NOT NULL DEFAULT 'AVAILABLE',
  UNIQUE KEY uq_demo_bed_number (room_id, bed_number),
  CONSTRAINT fk_demo_bed_room FOREIGN KEY (room_id) REFERENCES demo_rooms(room_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_parent_accounts (
  parent_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  login_id VARCHAR(60) NOT NULL UNIQUE,
  display_name VARCHAR(150) NOT NULL,
  student_id BIGINT UNSIGNED NOT NULL UNIQUE,
  CONSTRAINT fk_demo_parent_student FOREIGN KEY (student_id) REFERENCES demo_students(student_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_allocations (
  allocation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id BIGINT UNSIGNED NOT NULL UNIQUE,
  bed_id INT UNSIGNED NOT NULL UNIQUE,
  allocation_status ENUM('ACTIVE','ENDED') NOT NULL DEFAULT 'ACTIVE',
  allocated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_demo_allocation_student FOREIGN KEY (student_id) REFERENCES demo_students(student_id),
  CONSTRAINT fk_demo_allocation_bed FOREIGN KEY (bed_id) REFERENCES demo_beds(bed_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS demo_activity (
  activity_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id BIGINT UNSIGNED NULL,
  hostel_code VARCHAR(20) NULL,
  actor_role VARCHAR(20) NOT NULL,
  activity_type VARCHAR(40) NOT NULL,
  message VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_demo_activity_created (created_at),
  CONSTRAINT fk_demo_activity_student FOREIGN KEY (student_id) REFERENCES demo_students(student_id),
  CONSTRAINT fk_demo_activity_hostel FOREIGN KEY (hostel_code) REFERENCES demo_hostels(hostel_code)
) ENGINE=InnoDB;

INSERT IGNORE INTO demo_users (user_id, role_code, login_id, display_name, department_name, designation) VALUES
  (90001, 'VC', 'demo.vc', 'Demo Vice-Chancellor', NULL, 'Vice-Chancellor'),
  (90002, 'HOD', 'demo.hod', 'Demo Head of Department', 'Assamese Department', 'Head of Department'),
  (90003, 'WARDEN', 'demo.warden.jitu.borah', 'Dr. Jitu Borah', 'Assamese Department', 'Professor'),
  (90004, 'WARDEN', 'demo.warden.manoj.dutta', 'Dr. Manoj Dutta', 'Centre for Social Work and Studies (CSWS)', 'Professor'),
  (90005, 'WARDEN', 'demo.warden.pranjit.baruah', 'Pranjit Baruah', 'Centre for Studies in Physical Education and Sports (CSPES)', 'Professor');

INSERT IGNORE INTO demo_hostels (hostel_code, hostel_name, hostel_type, is_assigned) VALUES
  ('PNGBCN-A', 'Padmanath Gohain Baruah Chatra Nivas — Block A', 'BOYS', 1),
  ('PNGBCN-B', 'Padmanath Gohain Baruah Chatra Nivas — Block B', 'BOYS', 1),
  ('PNGBCN-C', 'Padmanath Gohain Baruah Chatra Nivas — Block C', 'BOYS', 1),
  ('MAHCN', 'Mafijuddin Ahmed Hazarika Chatra Nivas', 'BOYS', 1),
  ('MBCN', 'Madhab Chandra Borthakur Chatra Nivas', 'BOYS', 0);

INSERT IGNORE INTO demo_warden_assignments (user_id, hostel_code) VALUES
  (90003, 'PNGBCN-A'), (90003, 'PNGBCN-C'),
  (90004, 'PNGBCN-B'),
  (90005, 'MAHCN');
-- MBCN deliberately has no assigned Warden.

INSERT IGNORE INTO demo_floors (floor_id, hostel_code, floor_name, sort_order) VALUES
  (1,'PNGBCN-A','Ground Floor',1),(2,'PNGBCN-A','First Floor',2),
  (3,'PNGBCN-B','Ground Floor',1),(4,'PNGBCN-B','First Floor',2),
  (5,'PNGBCN-C','Ground Floor',1),(6,'PNGBCN-C','First Floor',2),
  (7,'MAHCN','Ground Floor',1),(8,'MAHCN','First Floor',2),
  (9,'MBCN','Ground Floor',1),(10,'MBCN','First Floor',2);

INSERT IGNORE INTO demo_rooms (room_id, floor_id, room_number, capacity) VALUES
  (1,1,'A-G01',2),(2,1,'A-G02',2),(3,2,'A-101',2),(4,2,'A-102',2),
  (5,3,'B-G01',2),(6,3,'B-G02',2),(7,4,'B-101',2),(8,4,'B-102',2),
  (9,5,'C-G01',2),(10,5,'C-G02',2),(11,6,'C-101',2),(12,6,'C-102',2),
  (13,7,'M-G01',2),(14,7,'M-G02',2),(15,8,'M-101',2),(16,8,'M-102',2),
  (17,9,'MB-G01',2),(18,9,'MB-G02',2),(19,10,'MB-101',2),(20,10,'MB-102',2);

INSERT IGNORE INTO demo_beds (bed_id, room_id, bed_number, status) VALUES
  (1,1,1,'OCCUPIED'),(2,1,2,'AVAILABLE'),(3,2,1,'AVAILABLE'),(4,2,2,'AVAILABLE'),
  (5,3,1,'AVAILABLE'),(6,3,2,'AVAILABLE'),(7,4,1,'AVAILABLE'),(8,4,2,'AVAILABLE'),
  (9,5,1,'OCCUPIED'),(10,5,2,'AVAILABLE'),(11,6,1,'AVAILABLE'),(12,6,2,'AVAILABLE'),
  (13,7,1,'AVAILABLE'),(14,7,2,'AVAILABLE'),(15,8,1,'AVAILABLE'),(16,8,2,'AVAILABLE'),
  (17,9,1,'OCCUPIED'),(18,9,2,'AVAILABLE'),(19,10,1,'AVAILABLE'),(20,10,2,'AVAILABLE'),
  (21,11,1,'AVAILABLE'),(22,11,2,'AVAILABLE'),(23,12,1,'AVAILABLE'),(24,12,2,'AVAILABLE'),
  (25,13,1,'OCCUPIED'),(26,13,2,'AVAILABLE'),(27,14,1,'AVAILABLE'),(28,14,2,'AVAILABLE'),
  (29,15,1,'AVAILABLE'),(30,15,2,'AVAILABLE'),(31,16,1,'AVAILABLE'),(32,16,2,'AVAILABLE'),
  (33,17,1,'OCCUPIED'),(34,17,2,'AVAILABLE'),(35,18,1,'AVAILABLE'),(36,18,2,'AVAILABLE'),
  (37,19,1,'AVAILABLE'),(38,19,2,'AVAILABLE'),(39,20,1,'AVAILABLE'),(40,20,2,'AVAILABLE');

INSERT IGNORE INTO demo_students
  (student_id, admission_code, full_name, department_name, programme_name, contact_phone, contact_email, parent_name, parent_relationship, parent_phone, parent_email, hostel_code, admission_status, warden_status, created_by_user_id)
VALUES
  (1,'DEMO-SEED-A-0001','DEMO SAMPLE — Ayan Das','Assamese Department','M.A. Assamese','0000000001','student-a@example.test','DEMO SAMPLE — Mira Das','Parent','0000000002','parent-a@example.test','PNGBCN-A','APPROVED','ACCEPTED',90002),
  (2,'DEMO-SEED-B-0001','DEMO SAMPLE — Bimal Saikia','Centre for Social Work and Studies (CSWS)','M.S.W.','0000000003','student-b@example.test','DEMO SAMPLE — Rina Saikia','Parent','0000000004','parent-b@example.test','PNGBCN-B','APPROVED','ACCEPTED',90002),
  (3,'DEMO-SEED-C-0001','DEMO SAMPLE — Chandan Bora','Assamese Department','M.A. Assamese','0000000005','student-c@example.test','DEMO SAMPLE — Nila Bora','Parent','0000000006','parent-c@example.test','PNGBCN-C','APPROVED','ACCEPTED',90002),
  (4,'DEMO-SEED-M-0001','DEMO SAMPLE — Dhruba Nath','Centre for Studies in Physical Education and Sports (CSPES)','B.P.Ed.','0000000007','student-m@example.test','DEMO SAMPLE — Juri Nath','Parent','0000000008','parent-m@example.test','MAHCN','APPROVED','ACCEPTED',90002),
  (5,'DEMO-SEED-MB-0001','DEMO SAMPLE — Eshan Bora','Assamese Department','M.A. Assamese','0000000009','student-mb@example.test','DEMO SAMPLE — Bina Bora','Parent','0000000010','parent-mb@example.test','MBCN','APPROVED','ACCEPTED',90002);

INSERT IGNORE INTO demo_parent_accounts (parent_id, login_id, display_name, student_id) VALUES
  (1,'DEMO-PARENT-A-0001','DEMO SAMPLE — Mira Das',1),
  (2,'DEMO-PARENT-B-0001','DEMO SAMPLE — Rina Saikia',2),
  (3,'DEMO-PARENT-C-0001','DEMO SAMPLE — Nila Bora',3),
  (4,'DEMO-PARENT-M-0001','DEMO SAMPLE — Juri Nath',4),
  (5,'DEMO-PARENT-MB-0001','DEMO SAMPLE — Bina Bora',5);

INSERT IGNORE INTO demo_allocations (allocation_id, student_id, bed_id, allocation_status) VALUES
  (1,1,1,'ACTIVE'),(2,2,9,'ACTIVE'),(3,3,17,'ACTIVE'),(4,4,25,'ACTIVE'),(5,5,33,'ACTIVE');

INSERT INTO demo_activity (student_id, hostel_code, actor_role, activity_type, message)
SELECT NULL, NULL, 'SYSTEM', 'DEMO_SEED', 'DEMO inventory initialized. All records in this database are fictional.'
WHERE NOT EXISTS (SELECT 1 FROM demo_activity WHERE activity_type = 'DEMO_SEED');

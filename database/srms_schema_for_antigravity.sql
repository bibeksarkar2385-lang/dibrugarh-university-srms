-- MySQL dump 10.13  Distrib 9.6.0, for macos15 (arm64)
--
-- Host: 127.0.0.1    Database: srms_hostel_management
-- ------------------------------------------------------
-- Server version	9.6.0

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `academic_semesters`
--

DROP TABLE IF EXISTS `academic_semesters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `academic_semesters` (
  `semester_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `semester_number` int NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('UPCOMING','ACTIVE','COMPLETED') DEFAULT 'UPCOMING',
  PRIMARY KEY (`semester_id`),
  UNIQUE KEY `semester_number` (`semester_number`,`academic_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `admission_decisions`
--

DROP TABLE IF EXISTS `admission_decisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admission_decisions` (
  `decision_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `application_id` bigint unsigned NOT NULL,
  `decision` enum('APPROVED','REJECTED') NOT NULL,
  `decided_by` bigint unsigned NOT NULL,
  `decision_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`decision_id`),
  KEY `fk_admission_application` (`application_id`),
  KEY `fk_admission_decided_by` (`decided_by`),
  CONSTRAINT `fk_admission_application` FOREIGN KEY (`application_id`) REFERENCES `hostel_applications` (`application_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_admission_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `audit_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `module` varchar(100) NOT NULL,
  `table_name` varchar(100) DEFAULT NULL,
  `record_id` bigint unsigned DEFAULT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_module` (`module`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `blocks`
--

DROP TABLE IF EXISTS `blocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `blocks` (
  `block_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `hostel_id` bigint unsigned NOT NULL,
  `block_code` varchar(30) NOT NULL,
  `block_name` varchar(100) NOT NULL,
  `description` text,
  `status` enum('ACTIVE','INACTIVE','MAINTENANCE') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`block_id`),
  UNIQUE KEY `uq_block_hostel_code` (`hostel_id`,`block_code`),
  CONSTRAINT `fk_blocks_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `complaints`
--

DROP TABLE IF EXISTS `complaints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaints` (
  `complaint_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `hostel_id` bigint unsigned NOT NULL,
  `complaint_type` enum('ELECTRICAL','FOOD','WATER','HYGIENE','OTHER') NOT NULL,
  `subject` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `complaint_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `status` enum('OPEN','ASSIGNED','IN_PROGRESS','RESOLVED','CLOSED','REJECTED') DEFAULT 'OPEN',
  `assigned_to` bigint unsigned DEFAULT NULL,
  `resolved_by` bigint unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `resolution_remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`complaint_id`),
  KEY `fk_complaint_student` (`student_id`),
  KEY `fk_complaint_assigned` (`assigned_to`),
  KEY `fk_complaint_resolved` (`resolved_by`),
  KEY `idx_complaint_status` (`status`),
  KEY `idx_complaint_type` (`complaint_type`),
  KEY `idx_complaint_hostel` (`hostel_id`),
  CONSTRAINT `fk_complaint_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_complaint_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`),
  CONSTRAINT `fk_complaint_resolved` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_complaint_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `departments` (
  `department_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `faculty_id` bigint unsigned NOT NULL,
  `department_code` varchar(30) NOT NULL,
  `department_name` varchar(150) NOT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  PRIMARY KEY (`department_id`),
  UNIQUE KEY `department_code` (`department_code`),
  KEY `fk_departments_faculty` (`faculty_id`),
  CONSTRAINT `fk_departments_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`faculty_id`)
) ENGINE=InnoDB AUTO_INCREMENT=35 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `faculties`
--

DROP TABLE IF EXISTS `faculties`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `faculties` (
  `faculty_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `faculty_code` varchar(30) NOT NULL,
  `faculty_name` varchar(150) NOT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  PRIMARY KEY (`faculty_id`),
  UNIQUE KEY `faculty_code` (`faculty_code`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `fees`
--

DROP TABLE IF EXISTS `fees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fees` (
  `fee_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `fee_type` enum('HOSTEL_FEE','MESS_FEE','SECURITY_DEPOSIT','OTHER') NOT NULL,
  `academic_year` varchar(20) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('PENDING','PARTIAL','PAID','CANCELLED') DEFAULT 'PENDING',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`fee_id`),
  KEY `fk_fee_student` (`student_id`),
  KEY `fk_fee_creator` (`created_by`),
  CONSTRAINT `fk_fee_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fee_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `chk_fee_amount` CHECK ((`amount` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `floor_secretary_assignments`
--

DROP TABLE IF EXISTS `floor_secretary_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `floor_secretary_assignments` (
  `assignment_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint unsigned NOT NULL,
  `floor_id` bigint unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('ACTIVE','ENDED') DEFAULT 'ACTIVE',
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`assignment_id`),
  KEY `fk_floor_secretary_staff` (`staff_id`),
  KEY `fk_floor_secretary_floor` (`floor_id`),
  CONSTRAINT `fk_floor_secretary_floor` FOREIGN KEY (`floor_id`) REFERENCES `floors` (`floor_id`),
  CONSTRAINT `fk_floor_secretary_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`staff_id`),
  CONSTRAINT `chk_floor_secretary_dates` CHECK (((`end_date` is null) or (`end_date` >= `start_date`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `floors`
--

DROP TABLE IF EXISTS `floors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `floors` (
  `floor_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `block_id` bigint unsigned NOT NULL,
  `floor_number` int NOT NULL,
  `floor_name` varchar(100) DEFAULT NULL,
  `description` text,
  `status` enum('ACTIVE','INACTIVE','MAINTENANCE') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`floor_id`),
  UNIQUE KEY `uq_floor_block_number` (`block_id`,`floor_number`),
  CONSTRAINT `fk_floors_block` FOREIGN KEY (`block_id`) REFERENCES `blocks` (`block_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `gate_entry_exit`
--

DROP TABLE IF EXISTS `gate_entry_exit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `gate_entry_exit` (
  `gate_log_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `hostel_id` bigint unsigned NOT NULL,
  `entry_time` datetime DEFAULT NULL,
  `exit_time` datetime DEFAULT NULL,
  `purpose` varchar(255) DEFAULT NULL,
  `status` enum('INSIDE','OUTSIDE','COMPLETED') DEFAULT 'INSIDE',
  `recorded_by` bigint unsigned DEFAULT NULL,
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`gate_log_id`),
  KEY `fk_gate_hostel` (`hostel_id`),
  KEY `fk_gate_user` (`recorded_by`),
  KEY `idx_gate_student` (`student_id`),
  KEY `idx_gate_status` (`status`),
  KEY `idx_gate_entry_time` (`entry_time`),
  CONSTRAINT `fk_gate_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`),
  CONSTRAINT `fk_gate_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `fk_gate_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `chk_gate_times` CHECK (((`exit_time` is null) or (`entry_time` is null) or (`exit_time` >= `entry_time`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `guard_assignments`
--

DROP TABLE IF EXISTS `guard_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `guard_assignments` (
  `assignment_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `guard_id` bigint unsigned NOT NULL,
  `hostel_id` bigint unsigned NOT NULL,
  `assignment_date` date NOT NULL,
  `shift` enum('13:00-21:00','21:00-05:00','05:00-13:00') NOT NULL,
  `status` enum('SCHEDULED','COMPLETED','CANCELLED') DEFAULT 'SCHEDULED',
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`assignment_id`),
  KEY `fk_guard_assignment_guard` (`guard_id`),
  KEY `fk_guard_assignment_hostel` (`hostel_id`),
  CONSTRAINT `fk_guard_assignment_guard` FOREIGN KEY (`guard_id`) REFERENCES `security_guards` (`guard_id`),
  CONSTRAINT `fk_guard_assignment_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `hostel_administrators`
--

DROP TABLE IF EXISTS `hostel_administrators`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `hostel_administrators` (
  `hostel_admin_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint unsigned NOT NULL,
  `hostel_id` bigint unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('ACTIVE','ENDED') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`hostel_admin_id`),
  KEY `fk_hostel_admin_staff` (`staff_id`),
  KEY `fk_hostel_admin_hostel` (`hostel_id`),
  CONSTRAINT `fk_hostel_admin_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`),
  CONSTRAINT `fk_hostel_admin_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`staff_id`),
  CONSTRAINT `chk_hostel_admin_dates` CHECK (((`end_date` is null) or (`end_date` >= `start_date`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `hostel_applications`
--

DROP TABLE IF EXISTS `hostel_applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `hostel_applications` (
  `application_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `preferred_hostel_id` bigint unsigned DEFAULT NULL,
  `application_date` date NOT NULL,
  `reason` text,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') DEFAULT 'PENDING',
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`application_id`),
  KEY `fk_application_student` (`student_id`),
  KEY `fk_application_hostel` (`preferred_hostel_id`),
  CONSTRAINT `fk_application_hostel` FOREIGN KEY (`preferred_hostel_id`) REFERENCES `hostels` (`hostel_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_application_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `hostel_attendance`
--

DROP TABLE IF EXISTS `hostel_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `hostel_attendance` (
  `attendance_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `attendance_date` date NOT NULL,
  `check_in_time` datetime DEFAULT NULL,
  `check_out_time` datetime DEFAULT NULL,
  `attendance_status` enum('PRESENT','ABSENT','LATE','ON_LEAVE') NOT NULL,
  `remarks` text,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`attendance_id`),
  UNIQUE KEY `uq_student_attendance_date` (`student_id`,`attendance_date`),
  KEY `fk_attendance_user` (`recorded_by`),
  CONSTRAINT `fk_attendance_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `fk_attendance_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `hostels`
--

DROP TABLE IF EXISTS `hostels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `hostels` (
  `hostel_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `hostel_code` varchar(30) NOT NULL,
  `hostel_name` varchar(150) NOT NULL,
  `hostel_type` enum('BOYS','GIRLS','MIXED') NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `description` text,
  `total_capacity` int unsigned DEFAULT '0',
  `status` enum('ACTIVE','INACTIVE','MAINTENANCE') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`hostel_id`),
  UNIQUE KEY `hostel_code` (`hostel_code`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `leave_requests`
--

DROP TABLE IF EXISTS `leave_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `leave_requests` (
  `leave_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` text NOT NULL,
  `application_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') DEFAULT 'PENDING',
  `approved_by` bigint unsigned DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`leave_id`),
  KEY `fk_leave_student` (`student_id`),
  KEY `fk_leave_approver` (`approved_by`),
  CONSTRAINT `fk_leave_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_leave_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `chk_leave_dates` CHECK ((`end_date` >= `start_date`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `library_visit_logs`
--

DROP TABLE IF EXISTS `library_visit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `library_visit_logs` (
  `visit_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `entry_time` datetime NOT NULL,
  `exit_time` datetime DEFAULT NULL,
  `entry_method` enum('QR','BARCODE','MANUAL','CARD') NOT NULL DEFAULT 'MANUAL',
  `exit_method` enum('QR','BARCODE','MANUAL','CARD') DEFAULT NULL,
  `entry_recorded_by` bigint unsigned DEFAULT NULL,
  `exit_recorded_by` bigint unsigned DEFAULT NULL,
  `visit_status` enum('INSIDE','COMPLETED','FLAGGED') NOT NULL DEFAULT 'INSIDE',
  `remarks` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`visit_id`),
  KEY `idx_library_student_entry` (`student_id`,`entry_time`),
  KEY `idx_library_visit_status` (`visit_status`,`entry_time`),
  KEY `fk_library_entry_user` (`entry_recorded_by`),
  KEY `fk_library_exit_user` (`exit_recorded_by`),
  CONSTRAINT `fk_library_entry_user` FOREIGN KEY (`entry_recorded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_library_exit_user` FOREIGN KEY (`exit_recorded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_library_visit_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_library_visit_times` CHECK (((`exit_time` is null) or (`exit_time` >= `entry_time`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `notices`
--

DROP TABLE IF EXISTS `notices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notices` (
  `notice_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `content` text NOT NULL,
  `notice_type` enum('GENERAL','HOSTEL','ACADEMIC','FEE','SECURITY','EMERGENCY') DEFAULT 'GENERAL',
  `created_by` bigint unsigned NOT NULL,
  `publish_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `expiry_date` datetime DEFAULT NULL,
  `status` enum('DRAFT','PUBLISHED','EXPIRED','ARCHIVED') DEFAULT 'DRAFT',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notice_id`),
  KEY `fk_notice_creator` (`created_by`),
  CONSTRAINT `fk_notice_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `notification_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `notice_id` bigint unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `notification_type` varchar(50) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `fk_notification_notice` (`notice_id`),
  KEY `idx_notification_user` (`user_id`,`is_read`),
  CONSTRAINT `fk_notification_notice` FOREIGN KEY (`notice_id`) REFERENCES `notices` (`notice_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `parent_student_relationships`
--

DROP TABLE IF EXISTS `parent_student_relationships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parent_student_relationships` (
  `relationship_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned NOT NULL,
  `student_id` bigint unsigned NOT NULL,
  `relationship_type` varchar(50) NOT NULL,
  `is_primary_contact` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`relationship_id`),
  UNIQUE KEY `uq_parent_student` (`parent_id`,`student_id`),
  KEY `fk_parent_relationship_student` (`student_id`),
  CONSTRAINT `fk_parent_relationship_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`parent_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_parent_relationship_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `parents`
--

DROP TABLE IF EXISTS `parents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `parents` (
  `parent_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `parent_name` varchar(150) NOT NULL,
  `relationship` varchar(50) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` text,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`parent_id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_parent_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `payment_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fee_id` bigint unsigned NOT NULL,
  `student_id` bigint unsigned NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payment_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `payment_method` enum('CASH','UPI','CARD','BANK_TRANSFER','ONLINE') NOT NULL,
  `transaction_reference` varchar(150) DEFAULT NULL,
  `status` enum('SUCCESS','FAILED','REFUNDED') DEFAULT 'SUCCESS',
  `received_by` bigint unsigned DEFAULT NULL,
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  KEY `fk_payment_fee` (`fee_id`),
  KEY `fk_payment_student` (`student_id`),
  KEY `fk_payment_receiver` (`received_by`),
  CONSTRAINT `fk_payment_fee` FOREIGN KEY (`fee_id`) REFERENCES `fees` (`fee_id`),
  CONSTRAINT `fk_payment_receiver` FOREIGN KEY (`received_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payment_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `chk_payment_amount` CHECK ((`amount` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `prefect_assignments`
--

DROP TABLE IF EXISTS `prefect_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `prefect_assignments` (
  `prefect_assignment_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint unsigned NOT NULL,
  `floor_id` bigint unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('ACTIVE','ENDED') DEFAULT 'ACTIVE',
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`prefect_assignment_id`),
  KEY `fk_prefect_staff` (`staff_id`),
  KEY `fk_prefect_floor` (`floor_id`),
  CONSTRAINT `fk_prefect_floor` FOREIGN KEY (`floor_id`) REFERENCES `floors` (`floor_id`),
  CONSTRAINT `fk_prefect_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`staff_id`),
  CONSTRAINT `chk_prefect_dates` CHECK (((`end_date` is null) or (`end_date` >= `start_date`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `programs`
--

DROP TABLE IF EXISTS `programs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `programs` (
  `program_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `department_id` bigint unsigned NOT NULL,
  `program_code` varchar(30) NOT NULL,
  `program_name` varchar(150) NOT NULL,
  `duration_years` decimal(3,1) DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  PRIMARY KEY (`program_id`),
  UNIQUE KEY `program_code` (`program_code`),
  KEY `fk_programs_department` (`department_id`),
  CONSTRAINT `fk_programs_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`)
) ENGINE=InnoDB AUTO_INCREMENT=66 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `receipts`
--

DROP TABLE IF EXISTS `receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receipts` (
  `receipt_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` bigint unsigned NOT NULL,
  `receipt_number` varchar(100) NOT NULL,
  `generated_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `generated_by` bigint unsigned DEFAULT NULL,
  `receipt_status` enum('GENERATED','CANCELLED') DEFAULT 'GENERATED',
  PRIMARY KEY (`receipt_id`),
  UNIQUE KEY `payment_id` (`payment_id`),
  UNIQUE KEY `receipt_number` (`receipt_number`),
  KEY `fk_receipt_generator` (`generated_by`),
  CONSTRAINT `fk_receipt_generator` FOREIGN KEY (`generated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_receipt_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `role_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `role_name` (`role_name`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `room_allocations`
--

DROP TABLE IF EXISTS `room_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `room_allocations` (
  `allocation_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `hostel_id` bigint unsigned NOT NULL,
  `block_id` bigint unsigned NOT NULL,
  `floor_id` bigint unsigned NOT NULL,
  `room_id` bigint unsigned NOT NULL,
  `application_id` bigint unsigned DEFAULT NULL,
  `allocation_start_date` date NOT NULL,
  `allocation_end_date` date DEFAULT NULL,
  `allocation_status` enum('ACTIVE','ENDED','CANCELLED') DEFAULT 'ACTIVE',
  `allocation_reason` varchar(255) DEFAULT NULL,
  `remarks` text,
  `allocated_by` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`allocation_id`),
  KEY `fk_allocation_hostel` (`hostel_id`),
  KEY `fk_allocation_block` (`block_id`),
  KEY `fk_allocation_floor` (`floor_id`),
  KEY `fk_allocation_application` (`application_id`),
  KEY `fk_allocation_user` (`allocated_by`),
  KEY `idx_allocation_student` (`student_id`),
  KEY `idx_allocation_room` (`room_id`),
  KEY `idx_allocation_status` (`allocation_status`),
  KEY `idx_allocation_dates` (`allocation_start_date`,`allocation_end_date`),
  CONSTRAINT `fk_allocation_application` FOREIGN KEY (`application_id`) REFERENCES `hostel_applications` (`application_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_allocation_block` FOREIGN KEY (`block_id`) REFERENCES `blocks` (`block_id`),
  CONSTRAINT `fk_allocation_floor` FOREIGN KEY (`floor_id`) REFERENCES `floors` (`floor_id`),
  CONSTRAINT `fk_allocation_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`),
  CONSTRAINT `fk_allocation_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`room_id`),
  CONSTRAINT `fk_allocation_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `fk_allocation_user` FOREIGN KEY (`allocated_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_allocation_dates` CHECK (((`allocation_end_date` is null) or (`allocation_end_date` >= `allocation_start_date`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_0900_ai_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_before_room_allocation` BEFORE INSERT ON `room_allocations` FOR EACH ROW BEGIN

    DECLARE room_capacity INT;
    DECLARE current_occupancy INT;

    SELECT capacity
    INTO room_capacity
    FROM rooms
    WHERE room_id = NEW.room_id;

    SELECT COUNT(*)
    INTO current_occupancy
    FROM room_allocations
    WHERE room_id = NEW.room_id
      AND allocation_status = 'ACTIVE';

    IF NEW.allocation_status = 'ACTIVE'
       AND current_occupancy >= room_capacity THEN

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
        'Room capacity exceeded';

    END IF;

END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_0900_ai_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_before_student_allocation` BEFORE INSERT ON `room_allocations` FOR EACH ROW BEGIN

    DECLARE active_allocations INT;

    SELECT COUNT(*)
    INTO active_allocations

    FROM room_allocations

    WHERE student_id = NEW.student_id
      AND allocation_status = 'ACTIVE';

    IF NEW.allocation_status = 'ACTIVE'
       AND active_allocations > 0 THEN

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
        'Student already has an active room allocation';

    END IF;

END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `rooms`
--

DROP TABLE IF EXISTS `rooms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rooms` (
  `room_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `floor_id` bigint unsigned NOT NULL,
  `room_number` varchar(30) NOT NULL,
  `room_type` enum('SINGLE','DOUBLE','TRIPLE','OTHER') DEFAULT 'DOUBLE',
  `capacity` int unsigned NOT NULL DEFAULT '1',
  `description` text,
  `status` enum('AVAILABLE','FULL','MAINTENANCE','INACTIVE') DEFAULT 'AVAILABLE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`room_id`),
  UNIQUE KEY `uq_room_floor_number` (`floor_id`,`room_number`),
  CONSTRAINT `fk_rooms_floor` FOREIGN KEY (`floor_id`) REFERENCES `floors` (`floor_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_room_capacity` CHECK ((`capacity` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `schema_migrations`
--

DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `version` varchar(100) NOT NULL,
  `description` varchar(255) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `security_deposits`
--

DROP TABLE IF EXISTS `security_deposits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_deposits` (
  `deposit_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `deposit_date` date NOT NULL,
  `refund_amount` decimal(12,2) DEFAULT '0.00',
  `refund_date` date DEFAULT NULL,
  `status` enum('HELD','REFUNDED','FORFEITED') DEFAULT 'HELD',
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`deposit_id`),
  KEY `fk_deposit_student` (`student_id`),
  CONSTRAINT `fk_deposit_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `chk_deposit_amount` CHECK ((`amount` >= 0)),
  CONSTRAINT `chk_refund_amount` CHECK ((`refund_amount` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `security_guards`
--

DROP TABLE IF EXISTS `security_guards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_guards` (
  `guard_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint unsigned NOT NULL,
  `guard_code` varchar(50) NOT NULL,
  `employment_type` enum('PERMANENT','CONTRACT','TEMPORARY') DEFAULT 'PERMANENT',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`guard_id`),
  UNIQUE KEY `staff_id` (`staff_id`),
  UNIQUE KEY `guard_code` (`guard_code`),
  CONSTRAINT `fk_security_guard_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `staff_profiles`
--

DROP TABLE IF EXISTS `staff_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_profiles` (
  `staff_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `employee_code` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `designation` varchar(150) DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE','RETIRED') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`staff_id`),
  UNIQUE KEY `employee_code` (`employee_code`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_academic_attendance`
--

DROP TABLE IF EXISTS `student_academic_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_academic_attendance` (
  `academic_attendance_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `semester_id` bigint unsigned DEFAULT NULL,
  `attendance_date` date NOT NULL,
  `course_code` varchar(30) DEFAULT NULL,
  `class_type` enum('LECTURE','TUTORIAL','PRACTICAL','OTHER') NOT NULL DEFAULT 'LECTURE',
  `attendance_status` enum('PRESENT','ABSENT','LATE','ON_LEAVE') NOT NULL,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`academic_attendance_id`),
  KEY `idx_academic_attendance_student_date` (`student_id`,`attendance_date`),
  KEY `idx_academic_attendance_semester` (`semester_id`),
  KEY `idx_academic_attendance_course` (`course_code`),
  KEY `fk_academic_attendance_recorder` (`recorded_by`),
  CONSTRAINT `fk_academic_attendance_recorder` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_academic_attendance_semester` FOREIGN KEY (`semester_id`) REFERENCES `academic_semesters` (`semester_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_academic_attendance_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_academic_results`
--

DROP TABLE IF EXISTS `student_academic_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_academic_results` (
  `result_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `semester_id` bigint unsigned NOT NULL,
  `sgpa` decimal(4,2) DEFAULT NULL,
  `cgpa` decimal(4,2) DEFAULT NULL,
  `result_status` enum('PASS','FAIL','PROMOTED','WITHHELD') DEFAULT NULL,
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`result_id`),
  UNIQUE KEY `uq_student_semester_result` (`student_id`,`semester_id`),
  KEY `fk_result_semester` (`semester_id`),
  CONSTRAINT `fk_result_semester` FOREIGN KEY (`semester_id`) REFERENCES `academic_semesters` (`semester_id`),
  CONSTRAINT `fk_result_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `chk_cgpa` CHECK (((`cgpa` is null) or ((`cgpa` >= 0) and (`cgpa` <= 10)))),
  CONSTRAINT `chk_sgpa` CHECK (((`sgpa` is null) or ((`sgpa` >= 0) and (`sgpa` <= 10))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_account_lifecycle`
--

DROP TABLE IF EXISTS `student_account_lifecycle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_account_lifecycle` (
  `lifecycle_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `account_status` enum('NOT_PROVISIONED','ACTIVE','SUSPENDED_HOSTEL_ENDED','SUSPENDED_ADMIN','REACTIVATED') NOT NULL DEFAULT 'NOT_PROVISIONED',
  `triggering_allocation_id` bigint unsigned DEFAULT NULL,
  `activated_at` datetime DEFAULT NULL,
  `suspended_at` datetime DEFAULT NULL,
  `suspension_reason` varchar(255) DEFAULT NULL,
  `reactivated_at` datetime DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`lifecycle_id`),
  UNIQUE KEY `uq_lifecycle_student` (`student_id`),
  UNIQUE KEY `uq_lifecycle_user` (`user_id`),
  CONSTRAINT `fk_lifecycle_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `fk_lifecycle_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_import_staging`
--

DROP TABLE IF EXISTS `student_import_staging`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_import_staging` (
  `excel_serial_no` int NOT NULL,
  `student_name` varchar(200) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `programme_name` varchar(255) NOT NULL,
  `course_code` varchar(50) NOT NULL,
  `department_name` varchar(255) NOT NULL,
  `academic_session` varchar(20) NOT NULL,
  `hostel_name` varchar(255) NOT NULL,
  `source_file` varchar(255) DEFAULT NULL,
  `staged_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`excel_serial_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_nc_dc_records`
--

DROP TABLE IF EXISTS `student_nc_dc_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_nc_dc_records` (
  `record_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `record_type` enum('NC','DC') NOT NULL,
  `effective_date` date NOT NULL,
  `academic_session` varchar(20) DEFAULT NULL,
  `reason` text NOT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `issued_by` bigint unsigned DEFAULT NULL,
  `status` enum('ACTIVE','REVOKED','EXPIRED') NOT NULL DEFAULT 'ACTIVE',
  `resolution_remarks` text,
  `resolved_by` bigint unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`record_id`),
  KEY `idx_nc_dc_student_date` (`student_id`,`effective_date`),
  KEY `idx_nc_dc_type_status` (`record_type`,`status`),
  KEY `fk_nc_dc_issuer` (`issued_by`),
  KEY `fk_nc_dc_resolver` (`resolved_by`),
  CONSTRAINT `fk_nc_dc_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_nc_dc_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_nc_dc_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_profile_details`
--

DROP TABLE IF EXISTS `student_profile_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_profile_details` (
  `student_id` bigint unsigned NOT NULL,
  `permanent_address` text,
  `correspondence_address` text,
  `emergency_contact_name` varchar(150) DEFAULT NULL,
  `emergency_contact_relationship` varchar(50) DEFAULT NULL,
  `emergency_contact_phone` varchar(20) DEFAULT NULL,
  `blood_group` varchar(5) DEFAULT NULL,
  `profile_verified` tinyint(1) NOT NULL DEFAULT '0',
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`),
  KEY `fk_student_profile_details_verifier` (`verified_by`),
  CONSTRAINT `fk_student_profile_details_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_student_profile_details_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_session_enrolments`
--

DROP TABLE IF EXISTS `student_session_enrolments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_session_enrolments` (
  `enrolment_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `academic_session` varchar(20) NOT NULL,
  `enrolment_type` enum('REGULAR','LATERAL_ENTRY','TRANSFER','OTHER') NOT NULL DEFAULT 'REGULAR',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('ACTIVE','COMPLETED','WITHDRAWN','TRANSFERRED') NOT NULL DEFAULT 'ACTIVE',
  `source_reference` varchar(150) DEFAULT NULL,
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`enrolment_id`),
  UNIQUE KEY `uq_student_academic_session` (`student_id`,`academic_session`),
  KEY `idx_session_status` (`academic_session`,`status`),
  CONSTRAINT `fk_session_enrolment_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_session_dates` CHECK (((`end_date` is null) or (`start_date` is null) or (`end_date` >= `start_date`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `students` (
  `student_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `registration_no` varchar(50) NOT NULL,
  `roll_no` varchar(50) DEFAULT NULL,
  `program_id` bigint unsigned NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('MALE','FEMALE','OTHER') DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `admission_date` date DEFAULT NULL,
  `student_status` enum('ACTIVE','GRADUATED','SUSPENDED','WITHDRAWN') DEFAULT 'ACTIVE',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `registration_no` (`registration_no`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `fk_students_program` (`program_id`),
  CONSTRAINT `fk_students_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`),
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_roles` (
  `user_id` bigint unsigned NOT NULL,
  `role_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `fk_user_roles_role` (`role_id`),
  CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `user_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '1',
  `password_changed_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `failed_login_attempts` int unsigned NOT NULL DEFAULT '0',
  `locked_until` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Temporary view structure for view `v_current_student_allocations`
--

DROP TABLE IF EXISTS `v_current_student_allocations`;
/*!50001 DROP VIEW IF EXISTS `v_current_student_allocations`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_current_student_allocations` AS SELECT 
 1 AS `allocation_id`,
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `student_name`,
 1 AS `hostel_id`,
 1 AS `hostel_name`,
 1 AS `block_id`,
 1 AS `block_name`,
 1 AS `floor_id`,
 1 AS `floor_name`,
 1 AS `room_id`,
 1 AS `room_number`,
 1 AS `allocation_start_date`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_library_study_summary`
--

DROP TABLE IF EXISTS `v_library_study_summary`;
/*!50001 DROP VIEW IF EXISTS `v_library_study_summary`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_library_study_summary` AS SELECT 
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `first_name`,
 1 AS `last_name`,
 1 AS `total_library_visits`,
 1 AS `total_completed_minutes`,
 1 AS `last_library_entry`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_room_occupancy`
--

DROP TABLE IF EXISTS `v_room_occupancy`;
/*!50001 DROP VIEW IF EXISTS `v_room_occupancy`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_room_occupancy` AS SELECT 
 1 AS `room_id`,
 1 AS `room_number`,
 1 AS `floor_id`,
 1 AS `floor_name`,
 1 AS `block_id`,
 1 AS `block_name`,
 1 AS `hostel_id`,
 1 AS `hostel_name`,
 1 AS `capacity`,
 1 AS `occupied_count`,
 1 AS `available_capacity`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_student_academic_overview`
--

DROP TABLE IF EXISTS `v_student_academic_overview`;
/*!50001 DROP VIEW IF EXISTS `v_student_academic_overview`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_student_academic_overview` AS SELECT 
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `first_name`,
 1 AS `last_name`,
 1 AS `program_name`,
 1 AS `department_name`,
 1 AS `recorded_semester_results`,
 1 AS `highest_recorded_cgpa`,
 1 AS `highest_recorded_sgpa`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_student_fee_balance`
--

DROP TABLE IF EXISTS `v_student_fee_balance`;
/*!50001 DROP VIEW IF EXISTS `v_student_fee_balance`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_student_fee_balance` AS SELECT 
 1 AS `student_id`,
 1 AS `total_fee`,
 1 AS `total_paid`,
 1 AS `outstanding_amount`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_student_residential_status`
--

DROP TABLE IF EXISTS `v_student_residential_status`;
/*!50001 DROP VIEW IF EXISTS `v_student_residential_status`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_student_residential_status` AS SELECT 
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `first_name`,
 1 AS `middle_name`,
 1 AS `last_name`,
 1 AS `hostel_id`,
 1 AS `hostel_name`,
 1 AS `block_id`,
 1 AS `block_name`,
 1 AS `floor_id`,
 1 AS `floor_name`,
 1 AS `room_id`,
 1 AS `room_number`,
 1 AS `allocation_start_date`,
 1 AS `allocation_status`,
 1 AS `residential_status`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_students_currently_inside`
--

DROP TABLE IF EXISTS `v_students_currently_inside`;
/*!50001 DROP VIEW IF EXISTS `v_students_currently_inside`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_students_currently_inside` AS SELECT 
 1 AS `gate_log_id`,
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `student_name`,
 1 AS `hostel_id`,
 1 AS `entry_time`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_students_currently_outside`
--

DROP TABLE IF EXISTS `v_students_currently_outside`;
/*!50001 DROP VIEW IF EXISTS `v_students_currently_outside`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_students_currently_outside` AS SELECT 
 1 AS `gate_log_id`,
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `student_name`,
 1 AS `hostel_id`,
 1 AS `entry_time`*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_students_on_leave`
--

DROP TABLE IF EXISTS `v_students_on_leave`;
/*!50001 DROP VIEW IF EXISTS `v_students_on_leave`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_students_on_leave` AS SELECT 
 1 AS `leave_id`,
 1 AS `student_id`,
 1 AS `registration_no`,
 1 AS `student_name`,
 1 AS `start_date`,
 1 AS `end_date`,
 1 AS `reason`*/;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `warden_assignments`
--

DROP TABLE IF EXISTS `warden_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `warden_assignments` (
  `assignment_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint unsigned NOT NULL,
  `hostel_id` bigint unsigned NOT NULL,
  `assignment_type` enum('WARDEN','ASSISTANT_WARDEN','CHIEF_WARDEN') NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('ACTIVE','ENDED') DEFAULT 'ACTIVE',
  `remarks` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`assignment_id`),
  KEY `fk_warden_staff` (`staff_id`),
  KEY `fk_warden_hostel` (`hostel_id`),
  CONSTRAINT `fk_warden_hostel` FOREIGN KEY (`hostel_id`) REFERENCES `hostels` (`hostel_id`),
  CONSTRAINT `fk_warden_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`staff_id`),
  CONSTRAINT `chk_warden_dates` CHECK (((`end_date` is null) or (`end_date` >= `start_date`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping events for database 'srms_hostel_management'
--

--
-- Dumping routines for database 'srms_hostel_management'
--

--
-- Final view structure for view `v_current_student_allocations`
--

/*!50001 DROP VIEW IF EXISTS `v_current_student_allocations`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_current_student_allocations` AS select `ra`.`allocation_id` AS `allocation_id`,`ra`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,concat(`s`.`first_name`,' ',coalesce(`s`.`last_name`,'')) AS `student_name`,`h`.`hostel_id` AS `hostel_id`,`h`.`hostel_name` AS `hostel_name`,`b`.`block_id` AS `block_id`,`b`.`block_name` AS `block_name`,`f`.`floor_id` AS `floor_id`,`f`.`floor_name` AS `floor_name`,`r`.`room_id` AS `room_id`,`r`.`room_number` AS `room_number`,`ra`.`allocation_start_date` AS `allocation_start_date` from (((((`room_allocations` `ra` join `students` `s` on((`s`.`student_id` = `ra`.`student_id`))) join `hostels` `h` on((`h`.`hostel_id` = `ra`.`hostel_id`))) join `blocks` `b` on((`b`.`block_id` = `ra`.`block_id`))) join `floors` `f` on((`f`.`floor_id` = `ra`.`floor_id`))) join `rooms` `r` on((`r`.`room_id` = `ra`.`room_id`))) where (`ra`.`allocation_status` = 'ACTIVE') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_library_study_summary`
--

/*!50001 DROP VIEW IF EXISTS `v_library_study_summary`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_library_study_summary` AS select `s`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,`s`.`first_name` AS `first_name`,`s`.`last_name` AS `last_name`,count(`lv`.`visit_id`) AS `total_library_visits`,sum((case when (`lv`.`exit_time` is not null) then timestampdiff(MINUTE,`lv`.`entry_time`,`lv`.`exit_time`) else 0 end)) AS `total_completed_minutes`,max(`lv`.`entry_time`) AS `last_library_entry` from (`students` `s` left join `library_visit_logs` `lv` on((`lv`.`student_id` = `s`.`student_id`))) group by `s`.`student_id`,`s`.`registration_no`,`s`.`first_name`,`s`.`last_name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_room_occupancy`
--

/*!50001 DROP VIEW IF EXISTS `v_room_occupancy`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_room_occupancy` AS select `r`.`room_id` AS `room_id`,`r`.`room_number` AS `room_number`,`f`.`floor_id` AS `floor_id`,`f`.`floor_name` AS `floor_name`,`b`.`block_id` AS `block_id`,`b`.`block_name` AS `block_name`,`h`.`hostel_id` AS `hostel_id`,`h`.`hostel_name` AS `hostel_name`,`r`.`capacity` AS `capacity`,count((case when (`ra`.`allocation_status` = 'ACTIVE') then `ra`.`student_id` end)) AS `occupied_count`,(`r`.`capacity` - count((case when (`ra`.`allocation_status` = 'ACTIVE') then `ra`.`student_id` end))) AS `available_capacity` from ((((`rooms` `r` join `floors` `f` on((`f`.`floor_id` = `r`.`floor_id`))) join `blocks` `b` on((`b`.`block_id` = `f`.`block_id`))) join `hostels` `h` on((`h`.`hostel_id` = `b`.`hostel_id`))) left join `room_allocations` `ra` on((`ra`.`room_id` = `r`.`room_id`))) group by `r`.`room_id`,`r`.`room_number`,`f`.`floor_id`,`f`.`floor_name`,`b`.`block_id`,`b`.`block_name`,`h`.`hostel_id`,`h`.`hostel_name`,`r`.`capacity` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_student_academic_overview`
--

/*!50001 DROP VIEW IF EXISTS `v_student_academic_overview`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_student_academic_overview` AS select `s`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,`s`.`first_name` AS `first_name`,`s`.`last_name` AS `last_name`,`p`.`program_name` AS `program_name`,`d`.`department_name` AS `department_name`,count(distinct `sar`.`result_id`) AS `recorded_semester_results`,max(`sar`.`cgpa`) AS `highest_recorded_cgpa`,max(`sar`.`sgpa`) AS `highest_recorded_sgpa` from (((`students` `s` join `programs` `p` on((`p`.`program_id` = `s`.`program_id`))) join `departments` `d` on((`d`.`department_id` = `p`.`department_id`))) left join `student_academic_results` `sar` on((`sar`.`student_id` = `s`.`student_id`))) group by `s`.`student_id`,`s`.`registration_no`,`s`.`first_name`,`s`.`last_name`,`p`.`program_name`,`d`.`department_name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_student_fee_balance`
--

/*!50001 DROP VIEW IF EXISTS `v_student_fee_balance`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_student_fee_balance` AS select `f`.`student_id` AS `student_id`,sum(`f`.`amount`) AS `total_fee`,coalesce(sum((case when (`p`.`status` = 'SUCCESS') then `p`.`amount` else 0 end)),0) AS `total_paid`,(sum(`f`.`amount`) - coalesce(sum((case when (`p`.`status` = 'SUCCESS') then `p`.`amount` else 0 end)),0)) AS `outstanding_amount` from (`fees` `f` left join `payments` `p` on((`p`.`fee_id` = `f`.`fee_id`))) where (`f`.`status` <> 'CANCELLED') group by `f`.`student_id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_student_residential_status`
--

/*!50001 DROP VIEW IF EXISTS `v_student_residential_status`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_student_residential_status` AS select `s`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,`s`.`first_name` AS `first_name`,`s`.`middle_name` AS `middle_name`,`s`.`last_name` AS `last_name`,`h`.`hostel_id` AS `hostel_id`,`h`.`hostel_name` AS `hostel_name`,`b`.`block_id` AS `block_id`,`b`.`block_name` AS `block_name`,`f`.`floor_id` AS `floor_id`,`f`.`floor_name` AS `floor_name`,`r`.`room_id` AS `room_id`,`r`.`room_number` AS `room_number`,`ra`.`allocation_start_date` AS `allocation_start_date`,`ra`.`allocation_status` AS `allocation_status`,(case when (`ra`.`allocation_id` is null) then 'NON_HOSTELLER' else 'HOSTELLER' end) AS `residential_status` from (((((`students` `s` left join `room_allocations` `ra` on(((`ra`.`student_id` = `s`.`student_id`) and (`ra`.`allocation_status` = 'ACTIVE')))) left join `hostels` `h` on((`h`.`hostel_id` = `ra`.`hostel_id`))) left join `blocks` `b` on((`b`.`block_id` = `ra`.`block_id`))) left join `floors` `f` on((`f`.`floor_id` = `ra`.`floor_id`))) left join `rooms` `r` on((`r`.`room_id` = `ra`.`room_id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_students_currently_inside`
--

/*!50001 DROP VIEW IF EXISTS `v_students_currently_inside`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_students_currently_inside` AS select `g`.`gate_log_id` AS `gate_log_id`,`g`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,concat(`s`.`first_name`,' ',coalesce(`s`.`last_name`,'')) AS `student_name`,`g`.`hostel_id` AS `hostel_id`,`g`.`entry_time` AS `entry_time` from (`gate_entry_exit` `g` join `students` `s` on((`s`.`student_id` = `g`.`student_id`))) where (`g`.`status` = 'INSIDE') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_students_currently_outside`
--

/*!50001 DROP VIEW IF EXISTS `v_students_currently_outside`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_students_currently_outside` AS select `g`.`gate_log_id` AS `gate_log_id`,`g`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,concat(`s`.`first_name`,' ',coalesce(`s`.`last_name`,'')) AS `student_name`,`g`.`hostel_id` AS `hostel_id`,`g`.`entry_time` AS `entry_time` from (`gate_entry_exit` `g` join `students` `s` on((`s`.`student_id` = `g`.`student_id`))) where (`g`.`status` = 'OUTSIDE') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_students_on_leave`
--

/*!50001 DROP VIEW IF EXISTS `v_students_on_leave`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_students_on_leave` AS select `lr`.`leave_id` AS `leave_id`,`lr`.`student_id` AS `student_id`,`s`.`registration_no` AS `registration_no`,concat(`s`.`first_name`,' ',coalesce(`s`.`last_name`,'')) AS `student_name`,`lr`.`start_date` AS `start_date`,`lr`.`end_date` AS `end_date`,`lr`.`reason` AS `reason` from (`leave_requests` `lr` join `students` `s` on((`s`.`student_id` = `lr`.`student_id`))) where ((`lr`.`status` = 'APPROVED') and (curdate() between `lr`.`start_date` and `lr`.`end_date`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-16 16:28:58

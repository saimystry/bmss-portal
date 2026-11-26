/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.16-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: bmss
-- ------------------------------------------------------
-- Server version	10.11.16-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `academic_years`
--

DROP TABLE IF EXISTS `academic_years`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `academic_years` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(40) NOT NULL,
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `status` enum('planned','active','archived') NOT NULL DEFAULT 'planned',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_academic_year_name` (`name`),
  KEY `idx_academic_year_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `academic_years`
--

LOCK TABLES `academic_years` WRITE;
/*!40000 ALTER TABLE `academic_years` DISABLE KEYS */;
INSERT INTO `academic_years` VALUES
(4,'2026-2027',NULL,NULL,'active','2026-11-14 10:42:13');
/*!40000 ALTER TABLE `academic_years` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `accounts_automation_status`
--

DROP TABLE IF EXISTS `accounts_automation_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounts_automation_status` (
  `job` enum('vouchers','payroll') NOT NULL,
  `outcome` enum('completed','skipped','failed') NOT NULL,
  `details` varchar(500) NOT NULL,
  `checked_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `accounts_automation_status`
--

LOCK TABLES `accounts_automation_status` WRITE;
/*!40000 ALTER TABLE `accounts_automation_status` DISABLE KEYS */;
/*!40000 ALTER TABLE `accounts_automation_status` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admission_application_documents`
--

DROP TABLE IF EXISTS `admission_application_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admission_application_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` bigint(20) unsigned NOT NULL,
  `title` varchar(120) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 0,
  `state` enum('missing','received','verified') NOT NULL DEFAULT 'missing',
  `verified_by` bigint(20) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_application_document` (`application_id`,`title`),
  KEY `verified_by` (`verified_by`),
  CONSTRAINT `admission_application_documents_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `admission_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `admission_application_documents_ibfk_2` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admission_application_documents`
--

LOCK TABLES `admission_application_documents` WRITE;
/*!40000 ALTER TABLE `admission_application_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `admission_application_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admission_applications`
--

DROP TABLE IF EXISTS `admission_applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admission_applications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned DEFAULT NULL,
  `full_name` varchar(180) NOT NULL,
  `contact_name` varchar(180) DEFAULT NULL,
  `contact_phone` varchar(40) DEFAULT NULL,
  `status` enum('inquiry','applied','review','accepted','waitlisted','closed','enrolled') NOT NULL DEFAULT 'inquiry',
  `profile` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`profile`)),
  `registration_amount_minor` int(10) unsigned DEFAULT NULL,
  `registration_method` enum('office','bank_transfer','on_challan') DEFAULT NULL,
  `registration_reference` varchar(100) DEFAULT NULL,
  `registration_recorded_by` bigint(20) unsigned DEFAULT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `provisional_until` date DEFAULT NULL,
  `provisional_reason` varchar(500) DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `registration_collected_minor` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_application_student` (`student_id`),
  KEY `idx_application_status` (`academic_year_id`,`status`,`id`),
  KEY `section_id` (`section_id`),
  KEY `created_by` (`created_by`),
  KEY `registration_recorded_by` (`registration_recorded_by`),
  CONSTRAINT `admission_applications_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `admission_applications_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `admission_applications_ibfk_3` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `admission_applications_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `admission_applications_ibfk_5` FOREIGN KEY (`registration_recorded_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admission_applications`
--

LOCK TABLES `admission_applications` WRITE;
/*!40000 ALTER TABLE `admission_applications` DISABLE KEYS */;
/*!40000 ALTER TABLE `admission_applications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admission_fee_challans`
--

DROP TABLE IF EXISTS `admission_fee_challans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admission_fee_challans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` bigint(20) unsigned DEFAULT NULL,
  `state` enum('requested','issued','revision_requested','paid') NOT NULL DEFAULT 'requested',
  `requested_by` bigint(20) unsigned NOT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `request_note` varchar(500) DEFAULT NULL,
  `revision_note` varchar(500) DEFAULT NULL,
  `revision_number` int(10) unsigned NOT NULL DEFAULT 0,
  `issued_by` bigint(20) unsigned DEFAULT NULL,
  `issued_at` datetime DEFAULT NULL,
  `due_on` date DEFAULT NULL,
  `line_items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`line_items`)),
  `total_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `paid_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `application_id` bigint(20) unsigned DEFAULT NULL,
  `consumer_number` varchar(80) DEFAULT NULL,
  `bill_number` varchar(100) DEFAULT NULL,
  `tuition_period` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admission_challan_enrollment` (`enrollment_id`),
  UNIQUE KEY `uq_admission_challan_application` (`application_id`),
  KEY `idx_admission_challan_state` (`state`,`id`),
  KEY `fk_admission_challan_requester` (`requested_by`),
  KEY `fk_admission_challan_issuer` (`issued_by`),
  CONSTRAINT `fk_admission_challan_application` FOREIGN KEY (`application_id`) REFERENCES `admission_applications` (`id`),
  CONSTRAINT `fk_admission_challan_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `student_enrollments` (`id`),
  CONSTRAINT `fk_admission_challan_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_admission_challan_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  CONSTRAINT `ck_admission_challan_balance` CHECK (`paid_minor` <= `total_minor`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admission_fee_challans`
--

LOCK TABLES `admission_fee_challans` WRITE;
/*!40000 ALTER TABLE `admission_fee_challans` DISABLE KEYS */;
/*!40000 ALTER TABLE `admission_fee_challans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admission_fee_payments`
--

DROP TABLE IF EXISTS `admission_fee_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admission_fee_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `challan_id` bigint(20) unsigned NOT NULL,
  `amount_minor` int(10) unsigned NOT NULL,
  `payment_reference` varchar(100) NOT NULL,
  `paid_on` date NOT NULL,
  `verified_by` bigint(20) unsigned NOT NULL,
  `verified_at` datetime NOT NULL DEFAULT current_timestamp(),
  `method` enum('one_bill','bank_receipt','bank_transfer') DEFAULT NULL,
  `evidence_mime` varchar(30) DEFAULT NULL,
  `evidence_blob` mediumblob DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admission_payment_reference` (`challan_id`,`payment_reference`),
  KEY `fk_admission_payment_verifier` (`verified_by`),
  CONSTRAINT `fk_admission_payment_challan` FOREIGN KEY (`challan_id`) REFERENCES `admission_fee_challans` (`id`),
  CONSTRAINT `fk_admission_payment_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`),
  CONSTRAINT `ck_admission_payment_positive` CHECK (`amount_minor` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admission_fee_payments`
--

LOCK TABLES `admission_fee_payments` WRITE;
/*!40000 ALTER TABLE `admission_fee_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `admission_fee_payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `application_errors`
--

DROP TABLE IF EXISTS `application_errors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `application_errors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_id` varchar(40) NOT NULL,
  `route` varchar(250) NOT NULL,
  `error_type` varchar(150) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_application_error_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `application_errors`
--

LOCK TABLES `application_errors` WRITE;
/*!40000 ALTER TABLE `application_errors` DISABLE KEYS */;
/*!40000 ALTER TABLE `application_errors` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_attendance`
--

DROP TABLE IF EXISTS `assessment_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_attendance` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `total_days` smallint(5) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assessment_attendance_section` (`academic_year_id`,`section_id`,`assessment_id`),
  KEY `fk_assessment_attendance_section` (`section_id`),
  KEY `fk_assessment_attendance_assessment` (`assessment_id`),
  KEY `fk_assessment_attendance_updater` (`updated_by`),
  CONSTRAINT `fk_assessment_attendance_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `fk_assessment_attendance_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_assessment_attendance_updater` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_assessment_attendance_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_attendance`
--

LOCK TABLES `assessment_attendance` WRITE;
/*!40000 ALTER TABLE `assessment_attendance` DISABLE KEYS */;
/*!40000 ALTER TABLE `assessment_attendance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_attendance_rows`
--

DROP TABLE IF EXISTS `assessment_attendance_rows`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_attendance_rows` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `attendance_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `days_attended` smallint(5) unsigned NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assessment_attendance_student` (`attendance_id`,`student_id`),
  KEY `fk_assessment_attendance_row_student` (`student_id`),
  CONSTRAINT `fk_assessment_attendance_row_parent` FOREIGN KEY (`attendance_id`) REFERENCES `assessment_attendance` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assessment_attendance_row_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_attendance_rows`
--

LOCK TABLES `assessment_attendance_rows` WRITE;
/*!40000 ALTER TABLE `assessment_attendance_rows` DISABLE KEYS */;
/*!40000 ALTER TABLE `assessment_attendance_rows` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_calculation_sources`
--

DROP TABLE IF EXISTS `assessment_calculation_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_calculation_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `target_assessment_id` bigint(20) unsigned NOT NULL,
  `source_assessment_id` bigint(20) unsigned NOT NULL,
  `component` enum('fa','sa') NOT NULL,
  `method` enum('sum','weighted') NOT NULL,
  `weight_percent` decimal(7,4) NOT NULL DEFAULT 0.0000,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_calculation_source` (`target_assessment_id`,`source_assessment_id`,`component`),
  KEY `fk_calc_source` (`source_assessment_id`),
  CONSTRAINT `fk_calc_source` FOREIGN KEY (`source_assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `fk_calc_target` FOREIGN KEY (`target_assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_calculation_sources`
--

LOCK TABLES `assessment_calculation_sources` WRITE;
/*!40000 ALTER TABLE `assessment_calculation_sources` DISABLE KEYS */;
/*!40000 ALTER TABLE `assessment_calculation_sources` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_components`
--

DROP TABLE IF EXISTS `assessment_components`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_components` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `component` enum('fa','sa') NOT NULL,
  `is_included` tinyint(1) NOT NULL DEFAULT 1,
  `maximum_marks` decimal(8,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_component_assessment` (`assessment_id`,`component`),
  CONSTRAINT `fk_component_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_components`
--

LOCK TABLES `assessment_components` WRITE;
/*!40000 ALTER TABLE `assessment_components` DISABLE KEYS */;
/*!40000 ALTER TABLE `assessment_components` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_overall_blend_sources`
--

DROP TABLE IF EXISTS `assessment_overall_blend_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_overall_blend_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `target_assessment_id` bigint(20) unsigned NOT NULL,
  `source_assessment_id` bigint(20) unsigned NOT NULL,
  `weight_percent` decimal(7,4) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_overall_blend_source` (`target_assessment_id`,`source_assessment_id`),
  KEY `fk_overall_blend_source` (`source_assessment_id`),
  CONSTRAINT `fk_overall_blend_source` FOREIGN KEY (`source_assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `fk_overall_blend_target` FOREIGN KEY (`target_assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_overall_blend_sources`
--

LOCK TABLES `assessment_overall_blend_sources` WRITE;
/*!40000 ALTER TABLE `assessment_overall_blend_sources` DISABLE KEYS */;
/*!40000 ALTER TABLE `assessment_overall_blend_sources` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessments`
--

DROP TABLE IF EXISTS `assessments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `structure_version_id` bigint(20) unsigned NOT NULL,
  `stable_key` varchar(100) NOT NULL,
  `type` enum('checkpoint','mid_term','final_term') NOT NULL,
  `name` varchar(140) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL,
  `mode` enum('standalone','calculated','overall_blend') NOT NULL DEFAULT 'standalone',
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `teacher_comments` tinyint(1) NOT NULL DEFAULT 0,
  `entry_deadline` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assessment_key_version` (`structure_version_id`,`stable_key`),
  UNIQUE KEY `uq_assessment_order_version` (`structure_version_id`,`sort_order`),
  KEY `idx_assessment_version_active` (`structure_version_id`,`is_active`),
  CONSTRAINT `fk_assessment_structure` FOREIGN KEY (`structure_version_id`) REFERENCES `exam_structure_versions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessments`
--

LOCK TABLES `assessments` WRITE;
/*!40000 ALTER TABLE `assessments` DISABLE KEYS */;
/*!40000 ALTER TABLE `assessments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_events`
--

DROP TABLE IF EXISTS `audit_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `actor_role` varchar(30) DEFAULT NULL,
  `action` varchar(120) NOT NULL,
  `entity_type` varchar(80) NOT NULL,
  `entity_id` varchar(120) DEFAULT NULL,
  `details` longtext DEFAULT NULL,
  `request_id` char(36) DEFAULT NULL,
  `ip_address` varbinary(16) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_actor_created` (`actor_id`,`created_at`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=248 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_events`
--

LOCK TABLES `audit_events` WRITE;
/*!40000 ALTER TABLE `audit_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `campus_planner_classes`
--

DROP TABLE IF EXISTS `campus_planner_classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `campus_planner_classes` (
  `planner_id` bigint(20) unsigned NOT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`planner_id`,`class_id`),
  KEY `class_id` (`class_id`),
  CONSTRAINT `campus_planner_classes_ibfk_1` FOREIGN KEY (`planner_id`) REFERENCES `campus_planners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `campus_planner_classes_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `campus_planner_classes`
--

LOCK TABLES `campus_planner_classes` WRITE;
/*!40000 ALTER TABLE `campus_planner_classes` DISABLE KEYS */;
/*!40000 ALTER TABLE `campus_planner_classes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `campus_planner_feedback`
--

DROP TABLE IF EXISTS `campus_planner_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `campus_planner_feedback` (
  `planner_id` bigint(20) unsigned NOT NULL,
  `teacher_id` bigint(20) unsigned NOT NULL,
  `usefulness` tinyint(3) unsigned NOT NULL,
  `clarity` tinyint(3) unsigned NOT NULL,
  `comment` varchar(2000) NOT NULL DEFAULT '',
  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,
  `alignment` tinyint(3) unsigned DEFAULT NULL CHECK (`alignment` between 1 and 5),
  `timing` tinyint(3) unsigned DEFAULT NULL CHECK (`timing` between 1 and 5),
  `materials` tinyint(3) unsigned DEFAULT NULL CHECK (`materials` between 1 and 5),
  PRIMARY KEY (`planner_id`,`teacher_id`),
  KEY `fk_planner_feedback_teacher` (`teacher_id`),
  CONSTRAINT `fk_planner_feedback_planner` FOREIGN KEY (`planner_id`) REFERENCES `campus_planners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_planner_feedback_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`),
  CONSTRAINT `ck_planner_feedback_usefulness` CHECK (`usefulness` between 1 and 5),
  CONSTRAINT `ck_planner_feedback_clarity` CHECK (`clarity` between 1 and 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `campus_planner_feedback`
--

LOCK TABLES `campus_planner_feedback` WRITE;
/*!40000 ALTER TABLE `campus_planner_feedback` DISABLE KEYS */;
/*!40000 ALTER TABLE `campus_planner_feedback` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `campus_planner_offerings`
--

DROP TABLE IF EXISTS `campus_planner_offerings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `campus_planner_offerings` (
  `planner_id` bigint(20) unsigned NOT NULL,
  `offering_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`planner_id`,`offering_id`),
  KEY `offering_id` (`offering_id`),
  CONSTRAINT `campus_planner_offerings_ibfk_1` FOREIGN KEY (`planner_id`) REFERENCES `campus_planners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `campus_planner_offerings_ibfk_2` FOREIGN KEY (`offering_id`) REFERENCES `subject_offerings` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `campus_planner_offerings`
--

LOCK TABLES `campus_planner_offerings` WRITE;
/*!40000 ALTER TABLE `campus_planner_offerings` DISABLE KEYS */;
/*!40000 ALTER TABLE `campus_planner_offerings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `campus_planner_viewer_grants`
--

DROP TABLE IF EXISTS `campus_planner_viewer_grants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `campus_planner_viewer_grants` (
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `planner_id` bigint(20) unsigned NOT NULL,
  `credential_stamp` char(64) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `restore_epoch` varchar(255) NOT NULL,
  `kind` enum('launch','session') NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `idx_planner_viewer_expiry` (`expires_at`),
  KEY `user_id` (`user_id`),
  KEY `planner_id` (`planner_id`),
  CONSTRAINT `campus_planner_viewer_grants_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `campus_planner_viewer_grants_ibfk_2` FOREIGN KEY (`planner_id`) REFERENCES `campus_planners` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `campus_planner_viewer_grants`
--

LOCK TABLES `campus_planner_viewer_grants` WRITE;
/*!40000 ALTER TABLE `campus_planner_viewer_grants` DISABLE KEYS */;
/*!40000 ALTER TABLE `campus_planner_viewer_grants` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `campus_planners`
--

DROP TABLE IF EXISTS `campus_planners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `campus_planners` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `file_key` char(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `page_count` smallint(5) unsigned NOT NULL,
  `shared_by` bigint(20) unsigned NOT NULL,
  `shared_at` datetime NOT NULL DEFAULT current_timestamp(),
  `withdrawn_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_key` (`file_key`),
  KEY `academic_year_id` (`academic_year_id`),
  KEY `shared_by` (`shared_by`),
  CONSTRAINT `campus_planners_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `campus_planners_ibfk_2` FOREIGN KEY (`shared_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `campus_planners`
--

LOCK TABLES `campus_planners` WRITE;
/*!40000 ALTER TABLE `campus_planners` DISABLE KEYS */;
/*!40000 ALTER TABLE `campus_planners` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `classes`
--

DROP TABLE IF EXISTS `classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `classes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classes_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `classes`
--

LOCK TABLES `classes` WRITE;
/*!40000 ALTER TABLE `classes` DISABLE KEYS */;
INSERT INTO `classes` VALUES
(7,'New Class',0,0),
(18,'I',0,1),
(19,'II',1,1);
/*!40000 ALTER TABLE `classes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_attendance_cases`
--

DROP TABLE IF EXISTS `exam_attendance_cases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `exam_attendance_cases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_set_id` bigint(20) unsigned NOT NULL,
  `revision_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `attendance_status` enum('absent','late','excused','other') NOT NULL,
  `status` enum('pending','resolved') NOT NULL DEFAULT 'pending',
  `awarded_fa` decimal(8,2) DEFAULT NULL,
  `awarded_sa` decimal(8,2) DEFAULT NULL,
  `awarded_grade` varchar(30) DEFAULT NULL,
  `decision_note` varchar(1000) DEFAULT NULL,
  `decided_by` bigint(20) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_case_row` (`result_set_id`,`revision_id`,`student_id`),
  KEY `idx_attendance_case_status` (`status`,`created_at`),
  KEY `fk_exam_case_revision` (`revision_id`),
  KEY `fk_exam_case_student` (`student_id`),
  KEY `fk_exam_case_decider` (`decided_by`),
  CONSTRAINT `fk_exam_case_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_exam_case_result` FOREIGN KEY (`result_set_id`) REFERENCES `result_sets` (`id`),
  CONSTRAINT `fk_exam_case_revision` FOREIGN KEY (`revision_id`) REFERENCES `result_revisions` (`id`),
  CONSTRAINT `fk_exam_case_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_attendance_cases`
--

LOCK TABLES `exam_attendance_cases` WRITE;
/*!40000 ALTER TABLE `exam_attendance_cases` DISABLE KEYS */;
/*!40000 ALTER TABLE `exam_attendance_cases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_structure_versions`
--

DROP TABLE IF EXISTS `exam_structure_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `exam_structure_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  `version_number` int(10) unsigned NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_structure_year_class_version` (`academic_year_id`,`class_id`,`version_number`),
  KEY `idx_structure_year_class` (`academic_year_id`,`class_id`,`version_number`),
  KEY `fk_structure_class` (`class_id`),
  KEY `fk_structure_creator` (`created_by`),
  CONSTRAINT `fk_structure_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_structure_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_structure_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_structure_versions`
--

LOCK TABLES `exam_structure_versions` WRITE;
/*!40000 ALTER TABLE `exam_structure_versions` DISABLE KEYS */;
/*!40000 ALTER TABLE `exam_structure_versions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `homeroom_assignments`
--

DROP TABLE IF EXISTS `homeroom_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `homeroom_assignments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `teacher_id` bigint(20) unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_homeroom_section_year_teacher` (`academic_year_id`,`section_id`,`teacher_id`),
  KEY `idx_homeroom_teacher_active` (`teacher_id`,`academic_year_id`,`is_active`),
  KEY `fk_homeroom_section` (`section_id`),
  CONSTRAINT `fk_homeroom_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_homeroom_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_homeroom_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `homeroom_assignments`
--

LOCK TABLES `homeroom_assignments` WRITE;
/*!40000 ALTER TABLE `homeroom_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `homeroom_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempt_limits`
--

DROP TABLE IF EXISTS `login_attempt_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempt_limits` (
  `bucket_hash` binary(32) NOT NULL,
  `failure_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `window_started_at` datetime NOT NULL,
  `blocked_until` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`bucket_hash`),
  KEY `idx_login_limit_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempt_limits`
--

LOCK TABLES `login_attempt_limits` WRITE;
/*!40000 ALTER TABLE `login_attempt_limits` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempt_limits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `monthly_fee_payments`
--

DROP TABLE IF EXISTS `monthly_fee_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `monthly_fee_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `voucher_id` bigint(20) unsigned NOT NULL,
  `amount_minor` int(10) unsigned NOT NULL,
  `method` enum('one_bill','bank_receipt','bank_transfer') NOT NULL,
  `reference` varchar(100) NOT NULL,
  `paid_on` date NOT NULL,
  `verified_by` bigint(20) unsigned NOT NULL,
  `verified_at` datetime NOT NULL DEFAULT current_timestamp(),
  `evidence_mime` varchar(30) DEFAULT NULL,
  `evidence_blob` mediumblob DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_monthly_fee_payment_ref` (`voucher_id`,`reference`),
  KEY `verified_by` (`verified_by`),
  CONSTRAINT `monthly_fee_payments_ibfk_1` FOREIGN KEY (`voucher_id`) REFERENCES `monthly_fee_vouchers` (`id`),
  CONSTRAINT `monthly_fee_payments_ibfk_2` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `monthly_fee_payments`
--

LOCK TABLES `monthly_fee_payments` WRITE;
/*!40000 ALTER TABLE `monthly_fee_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `monthly_fee_payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `monthly_fee_rates`
--

DROP TABLE IF EXISTS `monthly_fee_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `monthly_fee_rates` (
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  `tuition_minor` int(10) unsigned NOT NULL,
  `annual_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `ict_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `lms_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `admission_minor` int(10) unsigned DEFAULT NULL,
  `security_minor` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`academic_year_id`,`class_id`),
  KEY `class_id` (`class_id`),
  CONSTRAINT `monthly_fee_rates_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `monthly_fee_rates_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `monthly_fee_rates`
--

LOCK TABLES `monthly_fee_rates` WRITE;
/*!40000 ALTER TABLE `monthly_fee_rates` DISABLE KEYS */;
/*!40000 ALTER TABLE `monthly_fee_rates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `monthly_fee_settings`
--

DROP TABLE IF EXISTS `monthly_fee_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `monthly_fee_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `due_day` tinyint(3) unsigned NOT NULL DEFAULT 9,
  `annual_charge_month` tinyint(3) unsigned DEFAULT NULL,
  `auto_generate` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`due_day` between 1 and 28),
  CONSTRAINT `CONSTRAINT_2` CHECK (`annual_charge_month` between 1 and 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `monthly_fee_settings`
--

LOCK TABLES `monthly_fee_settings` WRITE;
/*!40000 ALTER TABLE `monthly_fee_settings` DISABLE KEYS */;
INSERT INTO `monthly_fee_settings` VALUES
(1,9,NULL,0);
/*!40000 ALTER TABLE `monthly_fee_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `monthly_fee_vouchers`
--

DROP TABLE IF EXISTS `monthly_fee_vouchers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `monthly_fee_vouchers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `period` date NOT NULL,
  `issued_on` date NOT NULL,
  `due_on` date NOT NULL,
  `student_name` varchar(180) NOT NULL,
  `father_name` varchar(180) DEFAULT NULL,
  `admission_number` varchar(80) NOT NULL,
  `class_name` varchar(120) NOT NULL,
  `section_name` varchar(120) NOT NULL,
  `consumer_number` varchar(80) DEFAULT NULL,
  `bill_number` varchar(100) DEFAULT NULL,
  `tuition_minor` int(10) unsigned NOT NULL,
  `annual_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `ict_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `lms_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `arrears_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `adjustment_minor` int(11) NOT NULL DEFAULT 0,
  `fine_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `total_minor` int(10) unsigned NOT NULL,
  `paid_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `late_fine_minor` int(10) unsigned NOT NULL DEFAULT 50000,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_monthly_voucher_student_period` (`student_id`,`period`),
  KEY `idx_monthly_voucher_period` (`period`,`id`),
  KEY `academic_year_id` (`academic_year_id`),
  CONSTRAINT `monthly_fee_vouchers_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `monthly_fee_vouchers_ibfk_2` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `ck_monthly_voucher_balance` CHECK (`paid_minor` <= `total_minor`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `monthly_fee_vouchers`
--

LOCK TABLES `monthly_fee_vouchers` WRITE;
/*!40000 ALTER TABLE `monthly_fee_vouchers` DISABLE KEYS */;
/*!40000 ALTER TABLE `monthly_fee_vouchers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `numeric_grade_bands`
--

DROP TABLE IF EXISTS `numeric_grade_bands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `numeric_grade_bands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `grade_label` varchar(30) NOT NULL,
  `minimum_percentage` decimal(5,2) unsigned NOT NULL,
  `is_passing` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_numeric_grade_label` (`grade_label`),
  UNIQUE KEY `uq_numeric_grade_minimum` (`minimum_percentage`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `numeric_grade_bands`
--

LOCK TABLES `numeric_grade_bands` WRITE;
/*!40000 ALTER TABLE `numeric_grade_bands` DISABLE KEYS */;
INSERT INTO `numeric_grade_bands` VALUES
(13,'F',0.00,0),
(14,'D',50.00,1),
(15,'C',60.00,1),
(16,'B',70.00,1),
(17,'A',80.00,1),
(18,'A*',90.00,1);
/*!40000 ALTER TABLE `numeric_grade_bands` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `one_bill_payment_references`
--

DROP TABLE IF EXISTS `one_bill_payment_references`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `one_bill_payment_references` (
  `reference_key` char(64) NOT NULL,
  `reference` varchar(100) NOT NULL,
  `voucher_type` enum('monthly','admission') NOT NULL,
  `voucher_id` bigint(20) unsigned NOT NULL,
  `verified_by` bigint(20) unsigned NOT NULL,
  `verified_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reference_key`),
  KEY `verified_by` (`verified_by`),
  CONSTRAINT `one_bill_payment_references_ibfk_1` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `one_bill_payment_references`
--

LOCK TABLES `one_bill_payment_references` WRITE;
/*!40000 ALTER TABLE `one_bill_payment_references` DISABLE KEYS */;
/*!40000 ALTER TABLE `one_bill_payment_references` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `operations_previews`
--

DROP TABLE IF EXISTS `operations_previews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `operations_previews` (
  `token` char(48) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `preview_type` varchar(40) NOT NULL,
  `payload` longtext NOT NULL,
  `source_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`token`),
  KEY `actor_id` (`actor_id`),
  CONSTRAINT `operations_previews_ibfk_1` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `operations_previews`
--

LOCK TABLES `operations_previews` WRITE;
/*!40000 ALTER TABLE `operations_previews` DISABLE KEYS */;
/*!40000 ALTER TABLE `operations_previews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payroll_batches`
--

DROP TABLE IF EXISTS `payroll_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `period` date NOT NULL,
  `state` enum('draft','submitted','returned','approved') NOT NULL DEFAULT 'draft',
  `prepared_by` bigint(20) unsigned NOT NULL,
  `reviewer_id` bigint(20) unsigned NOT NULL,
  `submitted_by` bigint(20) unsigned DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_note` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `period` (`period`),
  KEY `prepared_by` (`prepared_by`),
  KEY `reviewer_id` (`reviewer_id`),
  KEY `submitted_by` (`submitted_by`),
  CONSTRAINT `payroll_batches_ibfk_1` FOREIGN KEY (`prepared_by`) REFERENCES `users` (`id`),
  CONSTRAINT `payroll_batches_ibfk_2` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `payroll_batches_ibfk_3` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payroll_batches`
--

LOCK TABLES `payroll_batches` WRITE;
/*!40000 ALTER TABLE `payroll_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `payroll_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payroll_entries`
--

DROP TABLE IF EXISTS `payroll_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `employee_name` varchar(150) NOT NULL,
  `employee_number` varchar(80) DEFAULT NULL,
  `base_minor` int(10) unsigned NOT NULL,
  `allowance_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `deduction_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `tax_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `advance_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `attendance_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `net_minor` int(10) unsigned NOT NULL,
  `paid_on` date DEFAULT NULL,
  `payment_reference` varchar(100) DEFAULT NULL,
  `paid_by` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payroll_batch_employee` (`batch_id`,`user_id`),
  KEY `user_id` (`user_id`),
  KEY `paid_by` (`paid_by`),
  CONSTRAINT `payroll_entries_ibfk_1` FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`),
  CONSTRAINT `payroll_entries_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `payroll_entries_ibfk_3` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payroll_entries`
--

LOCK TABLES `payroll_entries` WRITE;
/*!40000 ALTER TABLE `payroll_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `payroll_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payroll_recurring_adjustments`
--

DROP TABLE IF EXISTS `payroll_recurring_adjustments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_recurring_adjustments` (
  `user_id` bigint(20) unsigned NOT NULL,
  `allowance_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `deduction_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `tax_minor` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `payroll_recurring_adjustments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payroll_recurring_adjustments`
--

LOCK TABLES `payroll_recurring_adjustments` WRITE;
/*!40000 ALTER TABLE `payroll_recurring_adjustments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payroll_recurring_adjustments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payroll_settings`
--

DROP TABLE IF EXISTS `payroll_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `reviewer_id` bigint(20) unsigned DEFAULT NULL,
  `auto_day` tinyint(3) unsigned DEFAULT NULL,
  `auto_preparer_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reviewer_id` (`reviewer_id`),
  KEY `fk_payroll_auto_preparer` (`auto_preparer_id`),
  CONSTRAINT `fk_payroll_auto_preparer` FOREIGN KEY (`auto_preparer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `payroll_settings_ibfk_1` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payroll_settings`
--

LOCK TABLES `payroll_settings` WRITE;
/*!40000 ALTER TABLE `payroll_settings` DISABLE KEYS */;
INSERT INTO `payroll_settings` VALUES
(1,NULL,NULL,NULL);
/*!40000 ALTER TABLE `payroll_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_card_comment_templates`
--

DROP TABLE IF EXISTS `report_card_comment_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_card_comment_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `version_number` int(10) unsigned NOT NULL,
  `html_content` mediumtext NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_comment_template_version` (`version_number`),
  KEY `fk_report_comment_template_creator` (`created_by`),
  CONSTRAINT `fk_report_comment_template_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_card_comment_templates`
--

LOCK TABLES `report_card_comment_templates` WRITE;
/*!40000 ALTER TABLE `report_card_comment_templates` DISABLE KEYS */;
/*!40000 ALTER TABLE `report_card_comment_templates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_card_templates`
--

DROP TABLE IF EXISTS `report_card_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_card_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `version_number` int(10) unsigned NOT NULL,
  `html_content` mediumtext NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_template_version` (`version_number`),
  KEY `fk_report_template_creator` (`created_by`),
  CONSTRAINT `fk_report_template_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_card_templates`
--

LOCK TABLES `report_card_templates` WRITE;
/*!40000 ALTER TABLE `report_card_templates` DISABLE KEYS */;
/*!40000 ALTER TABLE `report_card_templates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_job_items`
--

DROP TABLE IF EXISTS `report_job_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_job_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `status` enum('queued','completed','failed') NOT NULL DEFAULT 'queued',
  `snapshot` longtext DEFAULT NULL,
  `error_message` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_job_scope` (`job_id`,`section_id`,`assessment_id`),
  KEY `section_id` (`section_id`),
  KEY `assessment_id` (`assessment_id`),
  CONSTRAINT `report_job_items_ibfk_1` FOREIGN KEY (`job_id`) REFERENCES `report_jobs` (`id`),
  CONSTRAINT `report_job_items_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `report_job_items_ibfk_3` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_job_items`
--

LOCK TABLES `report_job_items` WRITE;
/*!40000 ALTER TABLE `report_job_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `report_job_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_jobs`
--

DROP TABLE IF EXISTS `report_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `status` enum('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
  `artifact_name` varchar(100) DEFAULT NULL,
  `error_message` varchar(1000) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `heartbeat_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `academic_year_id` (`academic_year_id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `report_jobs_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `report_jobs_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_jobs`
--

LOCK TABLES `report_jobs` WRITE;
/*!40000 ALTER TABLE `report_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `report_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_publications`
--

DROP TABLE IF EXISTS `report_publications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_publications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `assessment_key` varchar(100) NOT NULL,
  `version_number` int(10) unsigned NOT NULL,
  `status` enum('published','withdrawn') NOT NULL DEFAULT 'published',
  `source_hash` char(64) NOT NULL,
  `payload` longtext NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `published_by` bigint(20) unsigned NOT NULL,
  `published_at` datetime NOT NULL DEFAULT current_timestamp(),
  `withdrawn_by` bigint(20) unsigned DEFAULT NULL,
  `withdrawn_at` datetime DEFAULT NULL,
  `withdrawal_reason` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_publication_version` (`academic_year_id`,`section_id`,`assessment_key`,`version_number`),
  KEY `section_id` (`section_id`),
  KEY `assessment_id` (`assessment_id`),
  KEY `published_by` (`published_by`),
  KEY `withdrawn_by` (`withdrawn_by`),
  CONSTRAINT `report_publications_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `report_publications_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `report_publications_ibfk_3` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `report_publications_ibfk_4` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`),
  CONSTRAINT `report_publications_ibfk_5` FOREIGN KEY (`withdrawn_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_publications`
--

LOCK TABLES `report_publications` WRITE;
/*!40000 ALTER TABLE `report_publications` DISABLE KEYS */;
/*!40000 ALTER TABLE `report_publications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_approvals`
--

DROP TABLE IF EXISTS `result_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `result_approvals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_set_id` bigint(20) unsigned NOT NULL,
  `revision_id` bigint(20) unsigned NOT NULL,
  `reviewer_id` bigint(20) unsigned NOT NULL,
  `action` enum('approved','returned','reapproved') NOT NULL,
  `note` varchar(1000) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_approval_result_created` (`result_set_id`,`created_at`),
  KEY `fk_approval_revision` (`revision_id`),
  KEY `fk_approval_reviewer` (`reviewer_id`),
  CONSTRAINT `fk_approval_result` FOREIGN KEY (`result_set_id`) REFERENCES `result_sets` (`id`),
  CONSTRAINT `fk_approval_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_approval_revision` FOREIGN KEY (`revision_id`) REFERENCES `result_revisions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_approvals`
--

LOCK TABLES `result_approvals` WRITE;
/*!40000 ALTER TABLE `result_approvals` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_approvals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_calculation_inputs`
--

DROP TABLE IF EXISTS `result_calculation_inputs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `result_calculation_inputs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_revision_id` bigint(20) unsigned NOT NULL,
  `source_revision_id` bigint(20) unsigned NOT NULL,
  `source_assessment_id` bigint(20) unsigned NOT NULL,
  `component` enum('fa','sa') NOT NULL,
  `method` enum('sum','weighted') NOT NULL,
  `weight_percent` decimal(7,4) NOT NULL,
  `source_maximum` decimal(8,2) NOT NULL,
  `target_maximum` decimal(8,2) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_calculation_revision_source` (`result_revision_id`,`source_revision_id`,`component`),
  KEY `idx_calculation_source_revision` (`source_revision_id`),
  KEY `fk_calculation_input_assessment` (`source_assessment_id`),
  CONSTRAINT `fk_calculation_input_assessment` FOREIGN KEY (`source_assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `fk_calculation_input_result_revision` FOREIGN KEY (`result_revision_id`) REFERENCES `result_revisions` (`id`),
  CONSTRAINT `fk_calculation_input_source_revision` FOREIGN KEY (`source_revision_id`) REFERENCES `result_revisions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_calculation_inputs`
--

LOCK TABLES `result_calculation_inputs` WRITE;
/*!40000 ALTER TABLE `result_calculation_inputs` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_calculation_inputs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_overall_blend_inputs`
--

DROP TABLE IF EXISTS `result_overall_blend_inputs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `result_overall_blend_inputs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_revision_id` bigint(20) unsigned NOT NULL,
  `source_revision_id` bigint(20) unsigned NOT NULL,
  `source_assessment_id` bigint(20) unsigned NOT NULL,
  `weight_percent` decimal(7,4) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_overall_blend_input` (`result_revision_id`,`source_revision_id`),
  KEY `fk_overall_blend_input_source_revision` (`source_revision_id`),
  KEY `fk_overall_blend_input_assessment` (`source_assessment_id`),
  CONSTRAINT `fk_overall_blend_input_assessment` FOREIGN KEY (`source_assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `fk_overall_blend_input_revision` FOREIGN KEY (`result_revision_id`) REFERENCES `result_revisions` (`id`),
  CONSTRAINT `fk_overall_blend_input_source_revision` FOREIGN KEY (`source_revision_id`) REFERENCES `result_revisions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_overall_blend_inputs`
--

LOCK TABLES `result_overall_blend_inputs` WRITE;
/*!40000 ALTER TABLE `result_overall_blend_inputs` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_overall_blend_inputs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_revisions`
--

DROP TABLE IF EXISTS `result_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `result_revisions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_set_id` bigint(20) unsigned NOT NULL,
  `revision_number` int(10) unsigned NOT NULL,
  `structure_version_id` bigint(20) unsigned NOT NULL,
  `changed_by` bigint(20) unsigned NOT NULL,
  `source` enum('teacher','admin','super_admin','calculation') NOT NULL,
  `change_note` varchar(1000) DEFAULT NULL,
  `is_submitted` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_revision` (`result_set_id`,`revision_number`),
  KEY `fk_revision_structure` (`structure_version_id`),
  KEY `fk_revision_user` (`changed_by`),
  CONSTRAINT `fk_revision_result_set` FOREIGN KEY (`result_set_id`) REFERENCES `result_sets` (`id`),
  CONSTRAINT `fk_revision_structure` FOREIGN KEY (`structure_version_id`) REFERENCES `exam_structure_versions` (`id`),
  CONSTRAINT `fk_revision_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_revisions`
--

LOCK TABLES `result_revisions` WRITE;
/*!40000 ALTER TABLE `result_revisions` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_revisions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_sets`
--

DROP TABLE IF EXISTS `result_sets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `result_sets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `offering_id` bigint(20) unsigned NOT NULL,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `teacher_id` bigint(20) unsigned NOT NULL,
  `status` enum('draft','submitted','returned','approved') NOT NULL DEFAULT 'draft',
  `current_revision` int(10) unsigned NOT NULL DEFAULT 0,
  `submitted_at` datetime DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `review_note` varchar(1000) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_offering_assessment` (`offering_id`,`assessment_id`),
  KEY `idx_result_status_assessment` (`status`,`assessment_id`),
  KEY `idx_result_teacher_status` (`teacher_id`,`status`),
  KEY `fk_result_year` (`academic_year_id`),
  KEY `fk_result_assessment` (`assessment_id`),
  KEY `fk_result_approver` (`approved_by`),
  CONSTRAINT `fk_result_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_result_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `fk_result_offering` FOREIGN KEY (`offering_id`) REFERENCES `subject_offerings` (`id`),
  CONSTRAINT `fk_result_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_result_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_sets`
--

LOCK TABLES `result_sets` WRITE;
/*!40000 ALTER TABLE `result_sets` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_sets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_structure_conflicts`
--

DROP TABLE IF EXISTS `result_structure_conflicts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `result_structure_conflicts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_set_id` bigint(20) unsigned NOT NULL,
  `source_revision_id` bigint(20) unsigned NOT NULL,
  `target_assessment_id` bigint(20) unsigned DEFAULT NULL,
  `reason` varchar(500) NOT NULL,
  `status` enum('pending','resolved') NOT NULL DEFAULT 'pending',
  `resolution_note` varchar(1000) DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_structure_conflict_result` (`result_set_id`),
  KEY `idx_structure_conflict_status` (`status`,`created_at`),
  KEY `fk_structure_conflict_revision` (`source_revision_id`),
  KEY `fk_structure_conflict_target` (`target_assessment_id`),
  KEY `fk_structure_conflict_resolver` (`resolved_by`),
  CONSTRAINT `fk_structure_conflict_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_structure_conflict_result` FOREIGN KEY (`result_set_id`) REFERENCES `result_sets` (`id`),
  CONSTRAINT `fk_structure_conflict_revision` FOREIGN KEY (`source_revision_id`) REFERENCES `result_revisions` (`id`),
  CONSTRAINT `fk_structure_conflict_target` FOREIGN KEY (`target_assessment_id`) REFERENCES `assessments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_structure_conflicts`
--

LOCK TABLES `result_structure_conflicts` WRITE;
/*!40000 ALTER TABLE `result_structure_conflicts` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_structure_conflicts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schema_migrations`
--

DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `version` varchar(120) NOT NULL,
  `checksum` char(64) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schema_migrations`
--

LOCK TABLES `schema_migrations` WRITE;
/*!40000 ALTER TABLE `schema_migrations` DISABLE KEYS */;
INSERT INTO `schema_migrations` VALUES
('001-subject-grade-only','ac8fef88080f5dacc56ac1211a1ae24561e0559a5b53d6efce24f4fc99331283','2026-11-14 09:59:47'),
('002-configurable-grading-scale','b3d3df79a64ccf4e95b8dbbdadb36b9de074c215ea841c05590733f1d63d5301','2026-11-14 09:59:48'),
('003-production-readiness','5bff4425d24a6bfd5440184dac7eeac938da20e449e55e088c2ce161d4aa30bf','2026-11-14 09:59:48'),
('004-structure-conflict-resolution','444ffa28b6b3b30b51a549418866b816b74a84a1342972aa7292b607651049bd','2026-11-14 09:59:48'),
('005-calculation-provenance','420981951ae3a95b9aae9312c1dad2081ba1e53bfd45acf75f1f91b064ae6ed1','2026-11-14 09:59:48'),
('006-student-phone','a2f2337dfe13ad921d69cecad14c5bd5b4685fe2033c87d32570548995082c09','2026-11-14 09:59:48'),
('007-new-student-attendance','ffb75651b3950bead98cc2bcc57d32267a9ab0ec9f6b015e806684b967cca1be','2026-11-14 09:59:48'),
('008-assessment-attendance','9abb11321a947308d02e01393faf309084dddaa12afc72883cd49998c40bdd75','2026-11-14 09:59:48'),
('009-teacher-comments','d9f040e7f568cb81a5ddaa000c4ff40e2b4460191d3432d3c038d1508c35b164','2026-11-14 09:59:48'),
('010-overall-blend','1b007e4947bd65b5bfcf55a41f09a4a466cded9c60f6a5fa58040d210ea1503c','2026-11-14 09:59:48'),
('011-student-exceptions','d75081f907e50af7568aff60c9bc047aa67fd5730cd0d54d0739f80b478a8052','2026-11-14 09:59:48'),
('012-attendance-eligibility','b3f18a3714d8a15a20f98e2daaff24ef626475d7058f54a5a77a60531845604b','2026-11-14 09:59:48'),
('013-school-operations','2e11e204032380c85c89bb35e8769bf95f5963f883fb5f88e769631ff6b8132e','2026-11-14 09:59:48'),
('014-campus-staff-roles','2e7a2d50ee5940cc8feb733a5958dd875837efe62df2f6f8cfedca226e5c72af','2026-11-14 10:27:27'),
('015-campus-planners','935daa137812c83fb13117ff2ff8b161e62a8fbcdbf2dbc9e452f270307e20f6','2026-11-14 10:35:36'),
('016-planner-offerings','a8daf840b951fcdceef8659e32db57b086a77df5efd393ccd31fd3a21593ef86','2026-11-14 11:01:34'),
('017-planner-viewer-sessions','ec22b4fe9766beb5e14564bb6c6086cc44e6cecf7c737d4134d49c6a0c01f404','2026-11-14 14:00:25'),
('018-planner-feedback','2e6ac99935046edb1113238097f5aedffffe04a26dbe97de3106b69074298c94','2026-11-15 12:14:30'),
('019-planner-feedback-questions','30cd5a3a9b952433f74feeadf5dcf5cd5e2e2510fbc0767a8146a75110a9175e','2026-11-15 12:24:58'),
('020-school-personnel-and-admissions','3072c114f4e02a2b83df7b18aceb91e8ffa57c2eb72f1e16ae256552c93b138e','2026-11-15 13:24:20'),
('021-student-profile-photos','13155b745ea2d76b2a4264c4e3a658bd5af64b2c1fb375a06686fb8b1cacb142','2026-11-15 13:47:50'),
('022-admission-fee-challans','79bc0484d660dc0194fea8a225193be67bfba11f09b1c69ccd33c6b262e7e601','2026-11-15 14:27:41'),
('023-admission-applications','f1cdcb2275ae83b4fa61574cc8d820bffd063690de3f1b1b24474411b17f6c35','2026-11-15 17:50:11'),
('024-monthly-fee-vouchers','9d93426a7234a379558599d1f921a7d19fb75410d9ad5bfafe9bd2844941137f','2026-11-15 18:01:37'),
('025-staff-payroll','998a122fb931554e57f128bc094487ec2460d7728765dbdfecd589760d1e907a','2026-11-15 18:11:41'),
('026-admission-voucher-printing','49399d8b44dcec77dbb28aced34f7575155e5b8cd0b73b7b09328c452209b0e0','2026-11-15 18:14:48'),
('027-accounts-automation','900271e7456e896cc969caba3504b9f80d0f2ca7c6f74d0d6adcfb22861806f6','2026-11-15 18:21:25'),
('028-first-fee-class-rates','2ae6d58498a2c745b3e5021b0ff52a461480a96449026e21d2872838881ea3bc','2026-11-15 18:25:08'),
('029-account-payment-evidence','ebb3dda04084d5d5f2278c5e60ebcf0a57ddfb02cc047ed4a5e21b6c8b3e5235','2026-11-15 18:31:01'),
('030-registration-part-payments','beee32e855b6e0772a05ff7a86be7600e0db11a294ffaa24858367d36dab676e','2026-11-26 09:12:31'),
('031-section-fee-rates','f5a2603a19b8c593b5743523c93942f5bdc35528dd71c133ce2d89e9ef8d8df0','2026-11-26 09:12:31'),
('032-voucher-charge-periods','c4c2ec89be783cfe2fc9f3110c21dcd169266c337abce1c15937a1613796c8c5','2026-11-26 09:12:31'),
('033-remove-fee-voucher-templates','3dc49844e1317264c8c010fcc716d1e576471c35a1ab09848101e4e8f9911d78','2026-11-26 10:51:05'),
('034-missing-default-grading-scale','1ea3f1dc6791f5efbe578d61ffc1be1e85b83290f5a2cc1df7d2253fbab691b8','2026-11-26 10:51:05');
/*!40000 ALTER TABLE `schema_migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `school_attendance_periods`
--

DROP TABLE IF EXISTS `school_attendance_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_attendance_periods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  `assessment_key` varchar(100) NOT NULL,
  `starts_on` date NOT NULL,
  `ends_on` date NOT NULL,
  `updated_by` bigint(20) unsigned NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_school_period` (`academic_year_id`,`class_id`,`assessment_key`),
  KEY `class_id` (`class_id`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `school_attendance_periods_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `school_attendance_periods_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `school_attendance_periods_ibfk_3` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `school_attendance_periods`
--

LOCK TABLES `school_attendance_periods` WRITE;
/*!40000 ALTER TABLE `school_attendance_periods` DISABLE KEYS */;
/*!40000 ALTER TABLE `school_attendance_periods` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `school_calendar_days`
--

DROP TABLE IF EXISTS `school_calendar_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_calendar_days` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `calendar_date` date NOT NULL,
  `is_school_day` tinyint(1) NOT NULL,
  `label` varchar(200) NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_school_calendar` (`academic_year_id`,`calendar_date`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `school_calendar_days_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `school_calendar_days_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `school_calendar_days`
--

LOCK TABLES `school_calendar_days` WRITE;
/*!40000 ALTER TABLE `school_calendar_days` DISABLE KEYS */;
/*!40000 ALTER TABLE `school_calendar_days` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `section_fee_rates`
--

DROP TABLE IF EXISTS `section_fee_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `section_fee_rates` (
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `tuition_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `annual_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `admission_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `security_minor` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`academic_year_id`,`section_id`),
  KEY `section_id` (`section_id`),
  CONSTRAINT `section_fee_rates_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `section_fee_rates_ibfk_2` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `section_fee_rates`
--

LOCK TABLES `section_fee_rates` WRITE;
/*!40000 ALTER TABLE `section_fee_rates` DISABLE KEYS */;
/*!40000 ALTER TABLE `section_fee_rates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sections`
--

DROP TABLE IF EXISTS `sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `class_id` bigint(20) unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sections_class_name` (`class_id`,`name`),
  CONSTRAINT `fk_sections_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sections`
--

LOCK TABLES `sections` WRITE;
/*!40000 ALTER TABLE `sections` DISABLE KEYS */;
INSERT INTO `sections` VALUES
(4,7,'A',0),
(5,7,'B',0),
(16,18,'Earth',1),
(17,18,'Saturn',1),
(18,18,'Venus',1),
(19,19,'Neptune',1),
(20,19,'Mars',1);
/*!40000 ALTER TABLE `sections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `staff_notice_receipts`
--

DROP TABLE IF EXISTS `staff_notice_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_notice_receipts` (
  `user_id` bigint(20) unsigned NOT NULL,
  `notice_key` varchar(200) NOT NULL,
  `read_at` datetime DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`,`notice_key`),
  CONSTRAINT `staff_notice_receipts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `staff_notice_receipts`
--

LOCK TABLES `staff_notice_receipts` WRITE;
/*!40000 ALTER TABLE `staff_notice_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `staff_notice_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `staff_profiles`
--

DROP TABLE IF EXISTS `staff_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_profiles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `father_or_husband_name` varchar(180) DEFAULT NULL,
  `cnic` char(13) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `qualifications` text DEFAULT NULL,
  `professional_history` text DEFAULT NULL,
  `photo_mime` varchar(20) DEFAULT NULL,
  `photo_data` mediumblob DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_staff_profiles_cnic` (`cnic`),
  CONSTRAINT `fk_staff_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `staff_profiles`
--

LOCK TABLES `staff_profiles` WRITE;
/*!40000 ALTER TABLE `staff_profiles` DISABLE KEYS */;
/*!40000 ALTER TABLE `staff_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `staff_salary_history`
--

DROP TABLE IF EXISTS `staff_salary_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_salary_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `effective_month` date NOT NULL,
  `salary_minor` int(10) unsigned NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `recorded_by` bigint(20) unsigned NOT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_salary_month` (`user_id`,`effective_month`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `staff_salary_history_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `staff_salary_history_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `staff_salary_history`
--

LOCK TABLES `staff_salary_history` WRITE;
/*!40000 ALTER TABLE `staff_salary_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `staff_salary_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_admission_number_history`
--

DROP TABLE IF EXISTS `student_admission_number_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_admission_number_history` (
  `admission_number` varchar(80) NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`admission_number`),
  KEY `idx_admission_history_student` (`student_id`),
  CONSTRAINT `fk_admission_history_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_admission_number_history`
--

LOCK TABLES `student_admission_number_history` WRITE;
/*!40000 ALTER TABLE `student_admission_number_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_admission_number_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_enrollment_history`
--

DROP TABLE IF EXISTS `student_enrollment_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_enrollment_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `old_section_id` bigint(20) unsigned NOT NULL,
  `new_section_id` bigint(20) unsigned NOT NULL,
  `old_status` varchar(20) NOT NULL,
  `new_status` varchar(20) NOT NULL,
  `old_starts_on` date DEFAULT NULL,
  `new_starts_on` date DEFAULT NULL,
  `old_ends_on` date DEFAULT NULL,
  `new_ends_on` date DEFAULT NULL,
  `reason` varchar(1000) DEFAULT NULL,
  `changed_by` bigint(20) unsigned NOT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_enrollment_history_student` (`student_id`,`academic_year_id`,`changed_at`),
  KEY `fk_enrollment_history_enrollment` (`enrollment_id`),
  KEY `fk_enrollment_history_year` (`academic_year_id`),
  KEY `fk_enrollment_history_old_section` (`old_section_id`),
  KEY `fk_enrollment_history_new_section` (`new_section_id`),
  KEY `fk_enrollment_history_actor` (`changed_by`),
  CONSTRAINT `fk_enrollment_history_actor` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_enrollment_history_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `student_enrollments` (`id`),
  CONSTRAINT `fk_enrollment_history_new_section` FOREIGN KEY (`new_section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_enrollment_history_old_section` FOREIGN KEY (`old_section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_enrollment_history_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `fk_enrollment_history_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_enrollment_history`
--

LOCK TABLES `student_enrollment_history` WRITE;
/*!40000 ALTER TABLE `student_enrollment_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_enrollment_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_enrollments`
--

DROP TABLE IF EXISTS `student_enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_enrollments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `status` enum('active','inactive','sor','withdrawn','transferred','graduated') NOT NULL DEFAULT 'active',
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_enrollment_student_year` (`student_id`,`academic_year_id`),
  KEY `idx_enrollment_section_status` (`section_id`,`status`),
  KEY `idx_enrollment_year_status` (`academic_year_id`,`status`),
  CONSTRAINT `fk_enrollment_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_enrollment_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `fk_enrollment_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_enrollments`
--

LOCK TABLES `student_enrollments` WRITE;
/*!40000 ALTER TABLE `student_enrollments` DISABLE KEYS */;
INSERT INTO `student_enrollments` VALUES
(10,12,4,16,'active','2026-11-15',NULL,'2026-11-15 18:41:20'),
(11,13,4,16,'active','2026-11-15',NULL,'2026-11-15 18:41:20'),
(12,14,4,17,'active','2026-11-15',NULL,'2026-11-15 18:41:20'),
(13,15,4,17,'active','2026-11-15',NULL,'2026-11-15 18:41:20'),
(14,16,4,18,'active','2026-11-15',NULL,'2026-11-15 18:41:20'),
(15,17,4,18,'active','2026-11-15',NULL,'2026-11-15 18:41:21'),
(16,18,4,20,'active','2026-11-15',NULL,'2026-11-15 18:41:21'),
(17,19,4,20,'active','2026-11-15',NULL,'2026-11-15 18:41:21'),
(18,20,4,19,'active','2026-11-15',NULL,'2026-11-15 18:41:21'),
(19,21,4,19,'active','2026-11-15',NULL,'2026-11-15 18:41:21');
/*!40000 ALTER TABLE `student_enrollments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_exception_cases`
--

DROP TABLE IF EXISTS `student_exception_cases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_exception_cases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `case_type` enum('subject_exemption','assessment_exclusion','attendance_adjustment') NOT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `class_id` bigint(20) unsigned DEFAULT NULL,
  `section_id` bigint(20) unsigned DEFAULT NULL,
  `assessment_key` varchar(100) DEFAULT NULL,
  `eligible_days` smallint(5) unsigned DEFAULT NULL,
  `reason` varchar(1000) NOT NULL,
  `active_scope` varchar(240) DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `revoked_by` bigint(20) unsigned DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoke_reason` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_exception_scope` (`academic_year_id`,`student_id`,`active_scope`),
  KEY `idx_exception_year_student` (`academic_year_id`,`student_id`),
  KEY `fk_exception_student` (`student_id`),
  KEY `fk_exception_subject` (`subject_id`),
  KEY `fk_exception_class` (`class_id`),
  KEY `fk_exception_section` (`section_id`),
  KEY `fk_exception_creator` (`created_by`),
  KEY `fk_exception_revoker` (`revoked_by`),
  CONSTRAINT `fk_exception_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_exception_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_exception_revoker` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_exception_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_exception_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `fk_exception_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `fk_exception_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_exception_cases`
--

LOCK TABLES `student_exception_cases` WRITE;
/*!40000 ALTER TABLE `student_exception_cases` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_exception_cases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_family_profiles`
--

DROP TABLE IF EXISTS `student_family_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_family_profiles` (
  `student_id` bigint(20) unsigned NOT NULL,
  `father_name` varchar(180) DEFAULT NULL,
  `father_phone` varchar(40) DEFAULT NULL,
  `father_occupation` varchar(150) DEFAULT NULL,
  `father_email` varchar(254) DEFAULT NULL,
  `mother_name` varchar(180) DEFAULT NULL,
  `mother_phone` varchar(40) DEFAULT NULL,
  `mother_occupation` varchar(150) DEFAULT NULL,
  `mother_email` varchar(254) DEFAULT NULL,
  `emergency_name` varchar(180) DEFAULT NULL,
  `emergency_relationship` varchar(80) DEFAULT NULL,
  `emergency_phone` varchar(40) DEFAULT NULL,
  `home_address` varchar(300) DEFAULT NULL,
  PRIMARY KEY (`student_id`),
  CONSTRAINT `fk_student_family_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_family_profiles`
--

LOCK TABLES `student_family_profiles` WRITE;
/*!40000 ALTER TABLE `student_family_profiles` DISABLE KEYS */;
INSERT INTO `student_family_profiles` VALUES
(12,'Demo Kamran Malik','0000-1000001','Teacher','demo-father-001@example.test','Demo Hira Malik','0000-2000001','Designer','demo-mother-001@example.test','Demo Emergency Contact 001','Aunt','0000-3000001','Demo Address 001 (fictional)'),
(13,'Demo Faris Siddiqui','0000-1000002','Engineer','demo-father-002@example.test','Demo Amna Siddiqui','0000-2000002','Shopkeeper','demo-mother-002@example.test','Demo Emergency Contact 002','Aunt','0000-3000002','Demo Address 002 (fictional)'),
(14,'Demo Usman Qureshi','0000-1000003','Designer','demo-father-003@example.test','Demo Sara Qureshi','0000-2000003','Researcher','demo-mother-003@example.test','Demo Emergency Contact 003','Aunt','0000-3000003','Demo Address 003 (fictional)'),
(15,'Demo Adil Ahmed','0000-1000004','Shopkeeper','demo-father-004@example.test','Demo Nida Ahmed','0000-2000004','Teacher','demo-mother-004@example.test','Demo Emergency Contact 004','Aunt','0000-3000004','Demo Address 004 (fictional)'),
(16,'Demo Sameer Raza','0000-1000005','Researcher','demo-father-005@example.test','Demo Mariam Raza','0000-2000005','Engineer','demo-mother-005@example.test','Demo Emergency Contact 005','Aunt','0000-3000005','Demo Address 005 (fictional)'),
(17,'Demo Danish Khan','0000-1000006','Teacher','demo-father-006@example.test','Demo Ayesha Khan','0000-2000006','Designer','demo-mother-006@example.test','Demo Emergency Contact 006','Aunt','0000-3000006','Demo Address 006 (fictional)'),
(18,'Demo Bilal Hasan','0000-1000007','Engineer','demo-father-007@example.test','Demo Rabia Hasan','0000-2000007','Shopkeeper','demo-mother-007@example.test','Demo Emergency Contact 007','Aunt','0000-3000007','Demo Address 007 (fictional)'),
(19,'Demo Omar Mir','0000-1000008','Designer','demo-father-008@example.test','Demo Sana Mir','0000-2000008','Researcher','demo-mother-008@example.test','Demo Emergency Contact 008','Aunt','0000-3000008','Demo Address 008 (fictional)'),
(20,'Demo Saad Iqbal','0000-1000009','Shopkeeper','demo-father-009@example.test','Demo Noor Iqbal','0000-2000009','Teacher','demo-mother-009@example.test','Demo Emergency Contact 009','Aunt','0000-3000009','Demo Address 009 (fictional)'),
(21,'Demo Hassan Ali','0000-1000010','Researcher','demo-father-010@example.test','Demo Iqra Ali','0000-2000010','Engineer','demo-mother-010@example.test','Demo Emergency Contact 010','Aunt','0000-3000010','Demo Address 010 (fictional)');
/*!40000 ALTER TABLE `student_family_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_photos`
--

DROP TABLE IF EXISTS `student_photos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_photos` (
  `student_id` bigint(20) unsigned NOT NULL,
  `photo_data` mediumblob NOT NULL,
  PRIMARY KEY (`student_id`),
  CONSTRAINT `fk_student_photos_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ck_student_photo_size` CHECK (octet_length(`photo_data`) between 1 and 200000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_photos`
--

LOCK TABLES `student_photos` WRITE;
/*!40000 ALTER TABLE `student_photos` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_photos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_result_rows`
--

DROP TABLE IF EXISTS `student_result_rows`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_result_rows` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `revision_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `formative_marks` decimal(8,2) DEFAULT NULL,
  `summative_marks` decimal(8,2) DEFAULT NULL,
  `exam_attendance` enum('present','absent','late','excused','other','new_student','exempt') NOT NULL DEFAULT 'present',
  `grade` varchar(30) DEFAULT NULL,
  `effective_percentage` decimal(7,4) DEFAULT NULL,
  `eligible_maximum` decimal(12,4) DEFAULT NULL,
  `eligible_fa_maximum` decimal(12,4) DEFAULT NULL,
  `eligible_sa_maximum` decimal(12,4) DEFAULT NULL,
  `award_note` varchar(1000) DEFAULT NULL,
  `teacher_comment` varchar(1000) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_row_revision_student` (`revision_id`,`student_id`),
  KEY `idx_result_row_student` (`student_id`,`revision_id`),
  CONSTRAINT `fk_result_row_revision` FOREIGN KEY (`revision_id`) REFERENCES `result_revisions` (`id`),
  CONSTRAINT `fk_result_row_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_result_rows`
--

LOCK TABLES `student_result_rows` WRITE;
/*!40000 ALTER TABLE `student_result_rows` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_result_rows` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_support_notes`
--

DROP TABLE IF EXISTS `student_support_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_support_notes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `status` enum('open','in_progress','resolved') NOT NULL DEFAULT 'open',
  `note` varchar(2000) NOT NULL,
  `follow_up_on` date DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `academic_year_id` (`academic_year_id`),
  KEY `student_id` (`student_id`),
  KEY `assigned_to` (`assigned_to`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `student_support_notes_ibfk_1` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `student_support_notes_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `student_support_notes_ibfk_3` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`),
  CONSTRAINT `student_support_notes_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_support_notes`
--

LOCK TABLES `student_support_notes` WRITE;
/*!40000 ALTER TABLE `student_support_notes` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_support_notes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `students` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_number` varchar(80) NOT NULL,
  `full_name` varchar(180) NOT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` varchar(30) DEFAULT NULL,
  `guardian_name` varchar(180) DEFAULT NULL,
  `guardian_phone` varchar(40) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_admission_number` (`admission_number`),
  KEY `idx_students_name` (`full_name`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `students`
--

LOCK TABLES `students` WRITE;
/*!40000 ALTER TABLE `students` DISABLE KEYS */;
INSERT INTO `students` VALUES
(12,'DEMO-2026-001','Demo Ayaan Malik',NULL,'2019-03-14','Male','Hira Malik','0000-2000001','Fictional record for local testing.','2026-11-15 18:41:20','2026-11-15 18:41:20'),
(13,'DEMO-2026-002','Demo Maryam Siddiqui',NULL,'2019-05-21','Female','Amna Siddiqui','0000-2000002','Fictional record for local testing.','2026-11-15 18:41:20','2026-11-15 18:41:20'),
(14,'DEMO-2026-003','Demo Hamza Qureshi',NULL,'2019-07-08','Male','Sara Qureshi','0000-2000003','Fictional record for local testing.','2026-11-15 18:41:20','2026-11-15 18:41:20'),
(15,'DEMO-2026-004','Demo Inaya Ahmed',NULL,'2019-11-19','Female','Nida Ahmed','0000-2000004','Fictional record for local testing.','2026-11-15 18:41:20','2026-11-15 18:41:20'),
(16,'DEMO-2026-005','Demo Zain Raza',NULL,'2019-02-05','Male','Mariam Raza','0000-2000005','Fictional record for local testing.','2026-11-15 18:41:20','2026-11-15 18:41:20'),
(17,'DEMO-2026-006','Demo Hania Khan',NULL,'2019-09-27','Female','Ayesha Khan','0000-2000006','Fictional record for local testing.','2026-11-15 18:41:21','2026-11-15 18:41:21'),
(18,'DEMO-2026-007','Demo Kabir Hasan',NULL,'2018-04-16','Male','Rabia Hasan','0000-2000007','Fictional record for local testing.','2026-11-15 18:41:21','2026-11-15 18:41:21'),
(19,'DEMO-2026-008','Demo Alina Mir',NULL,'2018-06-12','Female','Sana Mir','0000-2000008','Fictional record for local testing.','2026-11-15 18:41:21','2026-11-15 18:41:21'),
(20,'DEMO-2026-009','Demo Rayyan Iqbal',NULL,'2018-08-23','Male','Noor Iqbal','0000-2000009','Fictional record for local testing.','2026-11-15 18:41:21','2026-11-15 18:41:21'),
(21,'DEMO-2026-010','Demo Zara Ali',NULL,'2018-10-03','Female','Iqra Ali','0000-2000010','Fictional record for local testing.','2026-11-15 18:41:21','2026-11-15 18:41:21');
/*!40000 ALTER TABLE `students` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subject_grade_options`
--

DROP TABLE IF EXISTS `subject_grade_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subject_grade_options` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `subject_id` bigint(20) unsigned NOT NULL,
  `grade_value` varchar(30) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subject_grade_value` (`subject_id`,`grade_value`),
  UNIQUE KEY `uq_subject_grade_order` (`subject_id`,`sort_order`),
  CONSTRAINT `fk_subject_grade_option_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subject_grade_options`
--

LOCK TABLES `subject_grade_options` WRITE;
/*!40000 ALTER TABLE `subject_grade_options` DISABLE KEYS */;
/*!40000 ALTER TABLE `subject_grade_options` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subject_offerings`
--

DROP TABLE IF EXISTS `subject_offerings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subject_offerings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_offering_year_section_subject` (`academic_year_id`,`section_id`,`subject_id`),
  KEY `idx_offerings_section` (`section_id`,`is_active`),
  KEY `fk_offering_subject` (`subject_id`),
  CONSTRAINT `fk_offering_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `fk_offering_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `fk_offering_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=36 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subject_offerings`
--

LOCK TABLES `subject_offerings` WRITE;
/*!40000 ALTER TABLE `subject_offerings` DISABLE KEYS */;
INSERT INTO `subject_offerings` VALUES
(7,4,4,1,0),
(8,4,5,1,0),
(18,4,16,12,1),
(19,4,16,14,1),
(20,4,16,13,1),
(21,4,17,12,1),
(22,4,17,14,1),
(23,4,17,13,1),
(24,4,18,12,1),
(25,4,18,15,1),
(26,4,18,14,1),
(27,4,18,13,1),
(28,4,20,12,1),
(29,4,20,15,1),
(30,4,20,14,1),
(31,4,20,13,1),
(32,4,19,12,1),
(33,4,19,15,1),
(34,4,19,14,1),
(35,4,19,13,1);
/*!40000 ALTER TABLE `subject_offerings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subjects`
--

DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subjects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `category` varchar(80) DEFAULT NULL,
  `grading_mode` enum('marks','grade') NOT NULL DEFAULT 'marks',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subjects_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subjects`
--

LOCK TABLES `subjects` WRITE;
/*!40000 ALTER TABLE `subjects` DISABLE KEYS */;
INSERT INTO `subjects` VALUES
(1,'New Subject','Core','marks',0),
(12,'English','Core','marks',1),
(13,'Urdu','Core','marks',1),
(14,'Maths','Core','marks',1),
(15,'ICT','Core','grade',1);
/*!40000 ALTER TABLE `subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `teacher_assignments`
--

DROP TABLE IF EXISTS `teacher_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `teacher_assignments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `offering_id` bigint(20) unsigned NOT NULL,
  `teacher_id` bigint(20) unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assignment_offering_teacher` (`offering_id`,`teacher_id`),
  KEY `idx_assignment_teacher_active` (`teacher_id`,`is_active`),
  CONSTRAINT `fk_assignment_offering` FOREIGN KEY (`offering_id`) REFERENCES `subject_offerings` (`id`),
  CONSTRAINT `fk_assignment_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `teacher_assignments`
--

LOCK TABLES `teacher_assignments` WRITE;
/*!40000 ALTER TABLE `teacher_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `teacher_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `teacher_profiles`
--

DROP TABLE IF EXISTS `teacher_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `teacher_profiles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_teacher_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `teacher_profiles`
--

LOCK TABLES `teacher_profiles` WRITE;
/*!40000 ALTER TABLE `teacher_profiles` DISABLE KEYS */;
/*!40000 ALTER TABLE `teacher_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_preferences`
--

DROP TABLE IF EXISTS `user_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_preferences` (
  `user_id` bigint(20) unsigned NOT NULL,
  `preference_key` varchar(80) NOT NULL,
  `preference_value` varchar(500) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`,`preference_key`),
  CONSTRAINT `fk_preference_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_preferences`
--

LOCK TABLES `user_preferences` WRITE;
/*!40000 ALTER TABLE `user_preferences` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_preferences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_workspace_roles`
--

DROP TABLE IF EXISTS `user_workspace_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_workspace_roles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `role` enum('admission_officer','accounts','hr') NOT NULL,
  PRIMARY KEY (`user_id`,`role`),
  CONSTRAINT `user_workspace_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_workspace_roles`
--

LOCK TABLES `user_workspace_roles` WRITE;
/*!40000 ALTER TABLE `user_workspace_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_workspace_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(80) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('teacher','admin','super_admin','principal','curriculum_team','accounts','hr','admission_officer') NOT NULL,
  `display_name` varchar(150) NOT NULL,
  `employee_number` varchar(80) DEFAULT NULL,
  `email` varchar(254) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_employee_number` (`employee_number`),
  KEY `idx_users_role_active` (`role`,`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=83 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `voucher_charge_periods`
--

DROP TABLE IF EXISTS `voucher_charge_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `voucher_charge_periods` (
  `period` date NOT NULL,
  `ict` tinyint(1) NOT NULL DEFAULT 0,
  `lms` tinyint(1) NOT NULL DEFAULT 0,
  `arrears` tinyint(1) NOT NULL DEFAULT 0,
  `adjustment` tinyint(1) NOT NULL DEFAULT 0,
  `fine` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` bigint(20) unsigned NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`period`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `voucher_charge_periods_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `voucher_charge_periods`
--

LOCK TABLES `voucher_charge_periods` WRITE;
/*!40000 ALTER TABLE `voucher_charge_periods` DISABLE KEYS */;
/*!40000 ALTER TABLE `voucher_charge_periods` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-26 10:51:06

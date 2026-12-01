CREATE DATABASE IF NOT EXISTS bmss
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE bmss;

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `academic_years` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(40) NOT NULL,
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `status` enum('planned','active','archived') NOT NULL DEFAULT 'planned',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_academic_year_name` (`name`),
  KEY `idx_academic_year_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `accounts_automation_status`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `accounts_automation_status` (
  `job` enum('vouchers','payroll') NOT NULL,
  `outcome` enum('completed','skipped','failed') NOT NULL,
  `details` varchar(500) NOT NULL,
  `checked_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admission_application_documents` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `admission_applications`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `admission_applications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `admission_fee_challans`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `admission_fee_challans` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `admission_fee_payments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `admission_fee_payments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `application_errors`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `application_errors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_id` varchar(40) NOT NULL,
  `route` varchar(250) NOT NULL,
  `error_type` varchar(150) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_application_error_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `assessment_attendance` (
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

CREATE TABLE IF NOT EXISTS `assessment_attendance_rows` (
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

CREATE TABLE IF NOT EXISTS `assessment_calculation_sources` (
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

CREATE TABLE IF NOT EXISTS `assessment_components` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `component` enum('fa','sa') NOT NULL,
  `is_included` tinyint(1) NOT NULL DEFAULT 1,
  `maximum_marks` decimal(8,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_component_assessment` (`assessment_id`,`component`),
  CONSTRAINT `fk_component_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `assessment_overall_blend_sources`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `assessment_overall_blend_sources` (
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

CREATE TABLE IF NOT EXISTS `assessments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `audit_events`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `audit_events` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `campus_planner_classes`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `campus_planner_classes` (
  `planner_id` bigint(20) unsigned NOT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`planner_id`,`class_id`),
  KEY `class_id` (`class_id`),
  CONSTRAINT `campus_planner_classes_ibfk_1` FOREIGN KEY (`planner_id`) REFERENCES `campus_planners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `campus_planner_classes_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `campus_planner_feedback` (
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

CREATE TABLE IF NOT EXISTS `campus_planner_offerings` (
  `planner_id` bigint(20) unsigned NOT NULL,
  `offering_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`planner_id`,`offering_id`),
  KEY `offering_id` (`offering_id`),
  CONSTRAINT `campus_planner_offerings_ibfk_1` FOREIGN KEY (`planner_id`) REFERENCES `campus_planners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `campus_planner_offerings_ibfk_2` FOREIGN KEY (`offering_id`) REFERENCES `subject_offerings` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `campus_planner_viewer_grants` (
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

CREATE TABLE IF NOT EXISTS `campus_planners` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `classes`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `classes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classes_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `exam_attendance_cases`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `exam_attendance_cases` (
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

CREATE TABLE IF NOT EXISTS `exam_structure_versions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `homeroom_assignments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `homeroom_assignments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `login_attempt_limits`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `login_attempt_limits` (
  `bucket_hash` binary(32) NOT NULL,
  `failure_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `window_started_at` datetime NOT NULL,
  `blocked_until` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`bucket_hash`),
  KEY `idx_login_limit_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket_hash` binary(32) NOT NULL,
  `request_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `window_started_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`bucket_hash`),
  KEY `idx_rate_limit_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `monthly_fee_payments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `monthly_fee_rates`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `monthly_fee_rates` (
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

CREATE TABLE IF NOT EXISTS `monthly_fee_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `due_day` tinyint(3) unsigned NOT NULL DEFAULT 9,
  `annual_charge_month` tinyint(3) unsigned DEFAULT NULL,
  `auto_generate` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`due_day` between 1 and 28),
  CONSTRAINT `CONSTRAINT_2` CHECK (`annual_charge_month` between 1 and 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `monthly_fee_vouchers` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `numeric_grade_bands`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `numeric_grade_bands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `grade_label` varchar(30) NOT NULL,
  `minimum_percentage` decimal(5,2) unsigned NOT NULL,
  `is_passing` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_numeric_grade_label` (`grade_label`),
  UNIQUE KEY `uq_numeric_grade_minimum` (`minimum_percentage`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `numeric_grade_bands` (`grade_label`, `minimum_percentage`, `is_passing`) VALUES
    ('F', 0.00, 0),
    ('D', 50.00, 1),
    ('C', 60.00, 1),
    ('B', 70.00, 1),
    ('A', 80.00, 1),
    ('A*', 90.00, 1);
--
-- Table structure for table `one_bill_payment_references`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `one_bill_payment_references` (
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

CREATE TABLE IF NOT EXISTS `operations_previews` (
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

CREATE TABLE IF NOT EXISTS `payroll_batches` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `payroll_entries`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `payroll_entries` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `payroll_recurring_adjustments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `payroll_recurring_adjustments` (
  `user_id` bigint(20) unsigned NOT NULL,
  `allowance_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `deduction_minor` int(10) unsigned NOT NULL DEFAULT 0,
  `tax_minor` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `payroll_recurring_adjustments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `payroll_settings` (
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

CREATE TABLE IF NOT EXISTS `report_card_comment_templates` (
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

CREATE TABLE IF NOT EXISTS `report_card_templates` (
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

CREATE TABLE IF NOT EXISTS `report_job_items` (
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

CREATE TABLE IF NOT EXISTS `report_jobs` (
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

CREATE TABLE IF NOT EXISTS `report_publications` (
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

CREATE TABLE IF NOT EXISTS `result_approvals` (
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

CREATE TABLE IF NOT EXISTS `result_calculation_inputs` (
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

CREATE TABLE IF NOT EXISTS `result_overall_blend_inputs` (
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

CREATE TABLE IF NOT EXISTS `result_revisions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `result_sets`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `result_sets` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `result_structure_conflicts`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `result_structure_conflicts` (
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

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` varchar(120) NOT NULL,
  `checksum` char(64) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `school_attendance_periods` (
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

CREATE TABLE IF NOT EXISTS `school_calendar_days` (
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

CREATE TABLE IF NOT EXISTS `section_fee_rates` (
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

CREATE TABLE IF NOT EXISTS `sections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `class_id` bigint(20) unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sections_class_name` (`class_id`,`name`),
  CONSTRAINT `fk_sections_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `staff_notice_receipts`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `staff_notice_receipts` (
  `user_id` bigint(20) unsigned NOT NULL,
  `notice_key` varchar(200) NOT NULL,
  `read_at` datetime DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`,`notice_key`),
  CONSTRAINT `staff_notice_receipts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_profiles` (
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

CREATE TABLE IF NOT EXISTS `staff_salary_history` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `student_admission_number_history`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `student_admission_number_history` (
  `admission_number` varchar(80) NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`admission_number`),
  KEY `idx_admission_history_student` (`student_id`),
  CONSTRAINT `fk_admission_history_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_enrollment_history` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `student_enrollments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `student_enrollments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `student_exception_cases`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `student_exception_cases` (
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

CREATE TABLE IF NOT EXISTS `student_family_profiles` (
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

CREATE TABLE IF NOT EXISTS `student_photos` (
  `student_id` bigint(20) unsigned NOT NULL,
  `photo_data` mediumblob NOT NULL,
  PRIMARY KEY (`student_id`),
  CONSTRAINT `fk_student_photos_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ck_student_photo_size` CHECK (octet_length(`photo_data`) between 1 and 200000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `student_result_rows` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `student_support_notes`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `student_support_notes` (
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

CREATE TABLE IF NOT EXISTS `students` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `subject_grade_options`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `subject_grade_options` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `subject_id` bigint(20) unsigned NOT NULL,
  `grade_value` varchar(30) NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subject_grade_value` (`subject_id`,`grade_value`),
  UNIQUE KEY `uq_subject_grade_order` (`subject_id`,`sort_order`),
  CONSTRAINT `fk_subject_grade_option_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `subject_offerings`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `subject_offerings` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `subjects`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `subjects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `category` varchar(80) DEFAULT NULL,
  `grading_mode` enum('marks','grade') NOT NULL DEFAULT 'marks',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subjects_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `teacher_assignments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `teacher_assignments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `teacher_profiles`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `teacher_profiles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_teacher_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_preferences` (
  `user_id` bigint(20) unsigned NOT NULL,
  `preference_key` varchar(80) NOT NULL,
  `preference_value` varchar(500) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`,`preference_key`),
  CONSTRAINT `fk_preference_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_workspace_roles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `role` enum('admission_officer','accounts','hr') NOT NULL,
  PRIMARY KEY (`user_id`,`role`),
  CONSTRAINT `user_workspace_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Table structure for table `voucher_charge_periods`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `voucher_charge_periods` (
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


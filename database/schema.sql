CREATE DATABASE IF NOT EXISTS bmss
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE bmss;

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(80) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('teacher', 'admin', 'super_admin', 'principal', 'curriculum_team', 'accounts', 'hr') NOT NULL,
    display_name VARCHAR(150) NOT NULL,
    employee_number VARCHAR(80) NULL,
    email VARCHAR(254) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_employee_number (employee_number),
    KEY idx_users_role_active (role, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempt_limits (
    bucket_hash BINARY(32) NOT NULL,
    failure_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    blocked_until DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_hash),
    KEY idx_login_limit_updated (updated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_profiles (
    user_id BIGINT UNSIGNED NOT NULL,
    phone VARCHAR(40) NULL,
    notes VARCHAR(500) NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_teacher_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS academic_years (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(40) NOT NULL,
    starts_on DATE NULL,
    ends_on DATE NULL,
    status ENUM('planned', 'active', 'archived') NOT NULL DEFAULT 'planned',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_academic_year_name (name),
    KEY idx_academic_year_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS classes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(80) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_classes_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sections (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sections_class_name (class_id, name),
    CONSTRAINT fk_sections_class FOREIGN KEY (class_id) REFERENCES classes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subjects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    category VARCHAR(80) NULL,
    grading_mode ENUM('marks', 'grade') NOT NULL DEFAULT 'marks',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_subjects_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subject_grade_options (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject_id BIGINT UNSIGNED NOT NULL,
    grade_value VARCHAR(30) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_subject_grade_value (subject_id, grade_value),
    UNIQUE KEY uq_subject_grade_order (subject_id, sort_order),
    CONSTRAINT fk_subject_grade_option_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS numeric_grade_bands (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    grade_label VARCHAR(30) NOT NULL,
    minimum_percentage DECIMAL(5,2) UNSIGNED NOT NULL,
    is_passing TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_numeric_grade_label (grade_label),
    UNIQUE KEY uq_numeric_grade_minimum (minimum_percentage)
) ENGINE=InnoDB;

INSERT IGNORE INTO numeric_grade_bands (grade_label, minimum_percentage, is_passing) VALUES
    ('F', 0.00, 0),
    ('D', 50.00, 1),
    ('C', 60.00, 1),
    ('B', 70.00, 1),
    ('A', 80.00, 1),
    ('A*', 90.00, 1);

CREATE TABLE IF NOT EXISTS students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admission_number VARCHAR(80) NOT NULL,
    full_name VARCHAR(180) NOT NULL,
    phone VARCHAR(40) NULL,
    date_of_birth DATE NULL,
    gender VARCHAR(30) NULL,
    guardian_name VARCHAR(180) NULL,
    guardian_phone VARCHAR(40) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_students_admission_number (admission_number),
    KEY idx_students_name (full_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_admission_number_history (
    admission_number VARCHAR(80) NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (admission_number),
    KEY idx_admission_history_student (student_id),
    CONSTRAINT fk_admission_history_student FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO student_admission_number_history (admission_number, student_id)
SELECT admission_number, id FROM students;

CREATE TABLE IF NOT EXISTS student_enrollments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    status ENUM('active', 'inactive', 'sor', 'withdrawn', 'transferred', 'graduated') NOT NULL DEFAULT 'active',
    starts_on DATE NULL,
    ends_on DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_enrollment_student_year (student_id, academic_year_id),
    KEY idx_enrollment_section_status (section_id, status),
    KEY idx_enrollment_year_status (academic_year_id, status),
    CONSTRAINT fk_enrollment_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_enrollment_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_enrollment_section FOREIGN KEY (section_id) REFERENCES sections(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_enrollment_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    old_section_id BIGINT UNSIGNED NOT NULL,
    new_section_id BIGINT UNSIGNED NOT NULL,
    old_status VARCHAR(20) NOT NULL,
    new_status VARCHAR(20) NOT NULL,
    old_starts_on DATE NULL,
    new_starts_on DATE NULL,
    old_ends_on DATE NULL,
    new_ends_on DATE NULL,
    reason VARCHAR(1000) NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_enrollment_history_student (student_id, academic_year_id, changed_at),
    CONSTRAINT fk_enrollment_history_enrollment FOREIGN KEY (enrollment_id) REFERENCES student_enrollments(id),
    CONSTRAINT fk_enrollment_history_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_enrollment_history_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_enrollment_history_old_section FOREIGN KEY (old_section_id) REFERENCES sections(id),
    CONSTRAINT fk_enrollment_history_new_section FOREIGN KEY (new_section_id) REFERENCES sections(id),
    CONSTRAINT fk_enrollment_history_actor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subject_offerings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_offering_year_section_subject (academic_year_id, section_id, subject_id),
    KEY idx_offerings_section (section_id, is_active),
    CONSTRAINT fk_offering_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_offering_section FOREIGN KEY (section_id) REFERENCES sections(id),
    CONSTRAINT fk_offering_subject FOREIGN KEY (subject_id) REFERENCES subjects(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offering_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    starts_on DATE NULL,
    ends_on DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assignment_offering_teacher (offering_id, teacher_id),
    KEY idx_assignment_teacher_active (teacher_id, is_active),
    CONSTRAINT fk_assignment_offering FOREIGN KEY (offering_id) REFERENCES subject_offerings(id),
    CONSTRAINT fk_assignment_teacher FOREIGN KEY (teacher_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS homeroom_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    starts_on DATE NULL,
    ends_on DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_homeroom_section_year_teacher (academic_year_id, section_id, teacher_id),
    KEY idx_homeroom_teacher_active (teacher_id, academic_year_id, is_active),
    CONSTRAINT fk_homeroom_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_homeroom_section FOREIGN KEY (section_id) REFERENCES sections(id),
    CONSTRAINT fk_homeroom_teacher FOREIGN KEY (teacher_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS exam_structure_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_structure_year_class_version (academic_year_id, class_id, version_number),
    KEY idx_structure_year_class (academic_year_id, class_id, version_number),
    CONSTRAINT fk_structure_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_structure_class FOREIGN KEY (class_id) REFERENCES classes(id),
    CONSTRAINT fk_structure_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    structure_version_id BIGINT UNSIGNED NOT NULL,
    stable_key VARCHAR(100) NOT NULL,
    type ENUM('checkpoint', 'mid_term', 'final_term') NOT NULL,
    name VARCHAR(140) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL,
    mode ENUM('standalone', 'calculated', 'overall_blend') NOT NULL DEFAULT 'standalone',
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    teacher_comments TINYINT(1) NOT NULL DEFAULT 0,
    entry_deadline DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assessment_key_version (structure_version_id, stable_key),
    UNIQUE KEY uq_assessment_order_version (structure_version_id, sort_order),
    KEY idx_assessment_version_active (structure_version_id, is_active),
    CONSTRAINT fk_assessment_structure FOREIGN KEY (structure_version_id) REFERENCES exam_structure_versions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_components (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    assessment_id BIGINT UNSIGNED NOT NULL,
    component ENUM('fa', 'sa') NOT NULL,
    is_included TINYINT(1) NOT NULL DEFAULT 1,
    maximum_marks DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_component_assessment (assessment_id, component),
    CONSTRAINT fk_component_assessment FOREIGN KEY (assessment_id) REFERENCES assessments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_calculation_sources (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    target_assessment_id BIGINT UNSIGNED NOT NULL,
    source_assessment_id BIGINT UNSIGNED NOT NULL,
    component ENUM('fa', 'sa') NOT NULL,
    method ENUM('sum', 'weighted') NOT NULL,
    weight_percent DECIMAL(7,4) NOT NULL DEFAULT 0,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_calculation_source (target_assessment_id, source_assessment_id, component),
    CONSTRAINT fk_calc_target FOREIGN KEY (target_assessment_id) REFERENCES assessments(id) ON DELETE CASCADE,
    CONSTRAINT fk_calc_source FOREIGN KEY (source_assessment_id) REFERENCES assessments(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_overall_blend_sources (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    target_assessment_id BIGINT UNSIGNED NOT NULL,
    source_assessment_id BIGINT UNSIGNED NOT NULL,
    weight_percent DECIMAL(7,4) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_overall_blend_source (target_assessment_id, source_assessment_id),
    CONSTRAINT fk_overall_blend_target FOREIGN KEY (target_assessment_id) REFERENCES assessments(id) ON DELETE CASCADE,
    CONSTRAINT fk_overall_blend_source FOREIGN KEY (source_assessment_id) REFERENCES assessments(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS result_sets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    assessment_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    status ENUM('draft', 'submitted', 'returned', 'approved') NOT NULL DEFAULT 'draft',
    current_revision INT UNSIGNED NOT NULL DEFAULT 0,
    submitted_at DATETIME NULL,
    approved_at DATETIME NULL,
    approved_by BIGINT UNSIGNED NULL,
    review_note VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_result_offering_assessment (offering_id, assessment_id),
    KEY idx_result_status_assessment (status, assessment_id),
    KEY idx_result_teacher_status (teacher_id, status),
    CONSTRAINT fk_result_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_result_offering FOREIGN KEY (offering_id) REFERENCES subject_offerings(id),
    CONSTRAINT fk_result_assessment FOREIGN KEY (assessment_id) REFERENCES assessments(id),
    CONSTRAINT fk_result_teacher FOREIGN KEY (teacher_id) REFERENCES users(id),
    CONSTRAINT fk_result_approver FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS result_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_set_id BIGINT UNSIGNED NOT NULL,
    revision_number INT UNSIGNED NOT NULL,
    structure_version_id BIGINT UNSIGNED NOT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    source ENUM('teacher', 'admin', 'super_admin', 'calculation') NOT NULL,
    change_note VARCHAR(1000) NULL,
    is_submitted TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_result_revision (result_set_id, revision_number),
    CONSTRAINT fk_revision_result_set FOREIGN KEY (result_set_id) REFERENCES result_sets(id),
    CONSTRAINT fk_revision_structure FOREIGN KEY (structure_version_id) REFERENCES exam_structure_versions(id),
    CONSTRAINT fk_revision_user FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS result_structure_conflicts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_set_id BIGINT UNSIGNED NOT NULL,
    source_revision_id BIGINT UNSIGNED NOT NULL,
    target_assessment_id BIGINT UNSIGNED NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('pending', 'resolved') NOT NULL DEFAULT 'pending',
    resolution_note VARCHAR(1000) NULL,
    resolved_by BIGINT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_structure_conflict_result (result_set_id),
    KEY idx_structure_conflict_status (status, created_at),
    CONSTRAINT fk_structure_conflict_result FOREIGN KEY (result_set_id) REFERENCES result_sets(id),
    CONSTRAINT fk_structure_conflict_revision FOREIGN KEY (source_revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_structure_conflict_target FOREIGN KEY (target_assessment_id) REFERENCES assessments(id),
    CONSTRAINT fk_structure_conflict_resolver FOREIGN KEY (resolved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS result_calculation_inputs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_revision_id BIGINT UNSIGNED NOT NULL,
    source_revision_id BIGINT UNSIGNED NOT NULL,
    source_assessment_id BIGINT UNSIGNED NOT NULL,
    component ENUM('fa', 'sa') NOT NULL,
    method ENUM('sum', 'weighted') NOT NULL,
    weight_percent DECIMAL(7,4) NOT NULL,
    source_maximum DECIMAL(8,2) NOT NULL,
    target_maximum DECIMAL(8,2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_calculation_revision_source (result_revision_id, source_revision_id, component),
    KEY idx_calculation_source_revision (source_revision_id),
    CONSTRAINT fk_calculation_input_result_revision FOREIGN KEY (result_revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_calculation_input_source_revision FOREIGN KEY (source_revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_calculation_input_assessment FOREIGN KEY (source_assessment_id) REFERENCES assessments(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS result_overall_blend_inputs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_revision_id BIGINT UNSIGNED NOT NULL,
    source_revision_id BIGINT UNSIGNED NOT NULL,
    source_assessment_id BIGINT UNSIGNED NOT NULL,
    weight_percent DECIMAL(7,4) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_overall_blend_input (result_revision_id, source_revision_id),
    CONSTRAINT fk_overall_blend_input_revision FOREIGN KEY (result_revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_overall_blend_input_source_revision FOREIGN KEY (source_revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_overall_blend_input_assessment FOREIGN KEY (source_assessment_id) REFERENCES assessments(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_result_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    revision_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    formative_marks DECIMAL(8,2) NULL,
    summative_marks DECIMAL(8,2) NULL,
    exam_attendance ENUM('present', 'absent', 'late', 'excused', 'other', 'new_student', 'exempt') NOT NULL DEFAULT 'present',
    grade VARCHAR(30) NULL,
    effective_percentage DECIMAL(7,4) NULL,
    eligible_maximum DECIMAL(12,4) NULL,
    eligible_fa_maximum DECIMAL(12,4) NULL,
    eligible_sa_maximum DECIMAL(12,4) NULL,
    award_note VARCHAR(1000) NULL,
    teacher_comment VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_result_row_revision_student (revision_id, student_id),
    KEY idx_result_row_student (student_id, revision_id),
    CONSTRAINT fk_result_row_revision FOREIGN KEY (revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_result_row_student FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS result_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_set_id BIGINT UNSIGNED NOT NULL,
    revision_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    action ENUM('approved', 'returned', 'reapproved') NOT NULL,
    note VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_approval_result_created (result_set_id, created_at),
    CONSTRAINT fk_approval_result FOREIGN KEY (result_set_id) REFERENCES result_sets(id),
    CONSTRAINT fk_approval_revision FOREIGN KEY (revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_approval_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS exam_attendance_cases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_set_id BIGINT UNSIGNED NOT NULL,
    revision_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    attendance_status ENUM('absent', 'late', 'excused', 'other') NOT NULL,
    status ENUM('pending', 'resolved') NOT NULL DEFAULT 'pending',
    awarded_fa DECIMAL(8,2) NULL,
    awarded_sa DECIMAL(8,2) NULL,
    awarded_grade VARCHAR(30) NULL,
    decision_note VARCHAR(1000) NULL,
    decided_by BIGINT UNSIGNED NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attendance_case_row (result_set_id, revision_id, student_id),
    KEY idx_attendance_case_status (status, created_at),
    CONSTRAINT fk_exam_case_result FOREIGN KEY (result_set_id) REFERENCES result_sets(id),
    CONSTRAINT fk_exam_case_revision FOREIGN KEY (revision_id) REFERENCES result_revisions(id),
    CONSTRAINT fk_exam_case_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_exam_case_decider FOREIGN KEY (decided_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    starts_on DATE NULL,
    ends_on DATE NULL,
    total_days SMALLINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_period (academic_year_id, section_id, name),
    CONSTRAINT fk_period_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_period_section FOREIGN KEY (section_id) REFERENCES sections(id),
    CONSTRAINT fk_period_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_period_definitions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    starts_on DATE NULL,
    ends_on DATE NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_period_definition_year_name (academic_year_id, name),
    KEY idx_report_period_definition_dates (academic_year_id, starts_on, ends_on),
    CONSTRAINT fk_period_definition_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_period_definition_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_period_definition_updater FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO report_period_definitions (academic_year_id, name, starts_on, ends_on, created_by, updated_by)
SELECT academic_year_id, name, MIN(starts_on), MAX(ends_on), MIN(created_by), MIN(created_by)
FROM report_periods
GROUP BY academic_year_id, name;

CREATE TABLE IF NOT EXISTS student_attendance_summaries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    report_period_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    days_attended SMALLINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attendance_period_student (report_period_id, student_id),
    CONSTRAINT fk_summary_period FOREIGN KEY (report_period_id) REFERENCES report_periods(id),
    CONSTRAINT fk_summary_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_summary_updater FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    assessment_id BIGINT UNSIGNED NOT NULL,
    total_days SMALLINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assessment_attendance_section (academic_year_id, section_id, assessment_id),
    CONSTRAINT fk_assessment_attendance_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_assessment_attendance_section FOREIGN KEY (section_id) REFERENCES sections(id),
    CONSTRAINT fk_assessment_attendance_assessment FOREIGN KEY (assessment_id) REFERENCES assessments(id),
    CONSTRAINT fk_assessment_attendance_updater FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_attendance_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attendance_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    days_attended SMALLINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assessment_attendance_student (attendance_id, student_id),
    CONSTRAINT fk_assessment_attendance_row_parent FOREIGN KEY (attendance_id) REFERENCES assessment_attendance(id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_attendance_row_student FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_card_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    version_number INT UNSIGNED NOT NULL,
    html_content MEDIUMTEXT NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_template_version (version_number),
    CONSTRAINT fk_report_template_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    preference_key VARCHAR(80) NOT NULL,
    preference_value VARCHAR(500) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, preference_key),
    CONSTRAINT fk_preference_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id BIGINT UNSIGNED NULL,
    actor_role VARCHAR(30) NULL,
    action VARCHAR(120) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id VARCHAR(120) NULL,
    details LONGTEXT NULL,
    request_id CHAR(36) NULL,
    ip_address VARBINARY(16) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_created (created_at),
    KEY idx_audit_actor_created (actor_id, created_at),
    KEY idx_audit_entity (entity_type, entity_id),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(120) NOT NULL,
    checksum CHAR(64) NOT NULL,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (version)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_exception_cases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    case_type ENUM('subject_exemption','assessment_exclusion','attendance_adjustment') NOT NULL,
    subject_id BIGINT UNSIGNED NULL,
    class_id BIGINT UNSIGNED NULL,
    section_id BIGINT UNSIGNED NULL,
    assessment_key VARCHAR(100) NULL,
    eligible_days SMALLINT UNSIGNED NULL,
    reason VARCHAR(1000) NOT NULL,
    active_scope VARCHAR(240) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_by BIGINT UNSIGNED NULL,
    revoked_at DATETIME NULL,
    revoke_reason VARCHAR(1000) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_student_exception_scope (academic_year_id,student_id,active_scope),
    KEY idx_exception_year_student (academic_year_id,student_id),
    CONSTRAINT fk_exception_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    CONSTRAINT fk_exception_student FOREIGN KEY (student_id) REFERENCES students(id),
    CONSTRAINT fk_exception_subject FOREIGN KEY (subject_id) REFERENCES subjects(id),
    CONSTRAINT fk_exception_class FOREIGN KEY (class_id) REFERENCES classes(id),
    CONSTRAINT fk_exception_section FOREIGN KEY (section_id) REFERENCES sections(id),
    CONSTRAINT fk_exception_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_exception_revoker FOREIGN KEY (revoked_by) REFERENCES users(id)
) ENGINE=InnoDB;


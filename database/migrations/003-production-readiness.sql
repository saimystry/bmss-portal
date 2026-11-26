USE bmjs_school;

CREATE TABLE IF NOT EXISTS login_attempt_limits (
    bucket_hash BINARY(32) NOT NULL,
    failure_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    blocked_until DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_hash),
    KEY idx_login_limit_updated (updated_at)
) ENGINE=InnoDB;

ALTER TABLE student_enrollments
    MODIFY status ENUM('active', 'inactive', 'sor', 'withdrawn', 'transferred', 'graduated') NOT NULL DEFAULT 'active';

UPDATE student_enrollments SET status = 'sor' WHERE status = 'withdrawn';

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

ALTER TABLE report_periods ADD COLUMN starts_on DATE NULL;
ALTER TABLE report_periods ADD COLUMN ends_on DATE NULL;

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

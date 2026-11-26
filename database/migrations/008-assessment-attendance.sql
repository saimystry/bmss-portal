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

DROP TABLE IF EXISTS student_attendance_summaries;
DROP TABLE IF EXISTS report_periods;
DROP TABLE IF EXISTS report_period_definitions;

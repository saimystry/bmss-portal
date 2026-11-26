CREATE TABLE student_exception_cases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    case_type ENUM('subject_exemption','assessment_exclusion') NOT NULL,
    subject_id BIGINT UNSIGNED NULL,
    class_id BIGINT UNSIGNED NULL,
    assessment_key VARCHAR(100) NULL,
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
    CONSTRAINT fk_exception_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_exception_revoker FOREIGN KEY (revoked_by) REFERENCES users(id)
) ENGINE=InnoDB;

ALTER TABLE student_result_rows ADD COLUMN eligible_maximum DECIMAL(12,4) NULL AFTER effective_percentage;
ALTER TABLE student_result_rows ADD COLUMN eligible_fa_maximum DECIMAL(12,4) NULL AFTER eligible_maximum;
ALTER TABLE student_result_rows ADD COLUMN eligible_sa_maximum DECIMAL(12,4) NULL AFTER eligible_fa_maximum;

ALTER TABLE student_result_rows MODIFY exam_attendance ENUM('present','absent','late','excused','other','new_student','exempt') NOT NULL DEFAULT 'present';

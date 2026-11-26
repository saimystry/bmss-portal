ALTER TABLE student_exception_cases MODIFY case_type ENUM('subject_exemption','assessment_exclusion','attendance_adjustment') NOT NULL;

ALTER TABLE student_exception_cases ADD COLUMN eligible_days SMALLINT UNSIGNED NULL AFTER assessment_key;

ALTER TABLE student_exception_cases ADD COLUMN section_id BIGINT UNSIGNED NULL AFTER class_id,
    ADD CONSTRAINT fk_exception_section FOREIGN KEY (section_id) REFERENCES sections(id);

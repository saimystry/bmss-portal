USE bmjs_school;

ALTER TABLE subjects
    ADD COLUMN grading_mode ENUM('marks', 'grade') NOT NULL DEFAULT 'marks';

CREATE TABLE subject_grade_options (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject_id BIGINT UNSIGNED NOT NULL,
    grade_value VARCHAR(30) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_subject_grade_value (subject_id, grade_value),
    UNIQUE KEY uq_subject_grade_order (subject_id, sort_order),
    CONSTRAINT fk_subject_grade_option_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE exam_attendance_cases
    ADD COLUMN awarded_grade VARCHAR(30) NULL AFTER awarded_sa;

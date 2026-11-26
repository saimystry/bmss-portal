ALTER TABLE assessments
    ADD COLUMN teacher_comments TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

ALTER TABLE student_result_rows
    ADD COLUMN teacher_comment VARCHAR(1000) NULL AFTER award_note;

CREATE TABLE report_card_comment_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    version_number INT UNSIGNED NOT NULL,
    html_content MEDIUMTEXT NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_comment_template_version (version_number),
    CONSTRAINT fk_report_comment_template_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

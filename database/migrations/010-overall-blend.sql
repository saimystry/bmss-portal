USE bmjs_school;

ALTER TABLE assessments
    MODIFY mode ENUM('standalone', 'calculated', 'overall_blend') NOT NULL DEFAULT 'standalone';

ALTER TABLE student_result_rows
    ADD COLUMN effective_percentage DECIMAL(7,4) NULL AFTER grade;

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

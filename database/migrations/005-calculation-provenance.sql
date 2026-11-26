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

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

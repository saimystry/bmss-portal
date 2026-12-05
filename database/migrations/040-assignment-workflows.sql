ALTER TABLE result_sets
    ADD COLUMN team_review_bypassed_at DATETIME DEFAULT NULL AFTER team_approved_by,
    ADD COLUMN team_review_bypassed_by BIGINT UNSIGNED DEFAULT NULL AFTER team_review_bypassed_at,
    ADD KEY idx_result_team_bypass (academic_year_id, status, team_review_bypassed_at),
    ADD CONSTRAINT fk_result_team_bypass_user FOREIGN KEY (team_review_bypassed_by) REFERENCES users (id);

CREATE TABLE temporary_homeroom_coverages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    regular_teacher_id BIGINT UNSIGNED NOT NULL,
    covering_teacher_id BIGINT UNSIGNED NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    reason VARCHAR(500) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by BIGINT UNSIGNED DEFAULT NULL,
    cancelled_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_temp_hrt_section_dates (academic_year_id, section_id, cancelled_at, starts_on, ends_on),
    KEY idx_temp_hrt_teacher_dates (covering_teacher_id, academic_year_id, cancelled_at, starts_on, ends_on),
    CONSTRAINT fk_temp_hrt_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id),
    CONSTRAINT fk_temp_hrt_section FOREIGN KEY (section_id) REFERENCES sections (id),
    CONSTRAINT fk_temp_hrt_regular_teacher FOREIGN KEY (regular_teacher_id) REFERENCES users (id),
    CONSTRAINT fk_temp_hrt_covering_teacher FOREIGN KEY (covering_teacher_id) REFERENCES users (id),
    CONSTRAINT fk_temp_hrt_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT fk_temp_hrt_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users (id),
    CONSTRAINT chk_temp_hrt_dates CHECK (starts_on <= ends_on),
    CONSTRAINT chk_temp_hrt_different_teachers CHECK (regular_teacher_id <> covering_teacher_id)
) ENGINE=InnoDB;

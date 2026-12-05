CREATE TABLE teacher_subject_leads (
    academic_year_id BIGINT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    lead_teacher_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    starts_on DATE DEFAULT NULL,
    ends_on DATE DEFAULT NULL,
    assigned_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (academic_year_id, class_id, subject_id),
    KEY idx_subject_lead_teacher (lead_teacher_id, academic_year_id, is_active),
    CONSTRAINT fk_subject_lead_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id),
    CONSTRAINT fk_subject_lead_class FOREIGN KEY (class_id) REFERENCES classes (id),
    CONSTRAINT fk_subject_lead_subject FOREIGN KEY (subject_id) REFERENCES subjects (id),
    CONSTRAINT fk_subject_lead_teacher FOREIGN KEY (lead_teacher_id) REFERENCES users (id),
    CONSTRAINT fk_subject_lead_assigned_by FOREIGN KEY (assigned_by) REFERENCES users (id),
    CONSTRAINT fk_subject_lead_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB;

ALTER TABLE result_sets
    ADD COLUMN team_approved_at DATETIME DEFAULT NULL AFTER submitted_at,
    ADD COLUMN team_approved_by BIGINT UNSIGNED DEFAULT NULL AFTER team_approved_at,
    ADD KEY idx_result_team_review (academic_year_id, status, team_approved_at),
    ADD CONSTRAINT fk_result_team_approver FOREIGN KEY (team_approved_by) REFERENCES users (id);

ALTER TABLE result_approvals
    MODIFY action ENUM('team_approved', 'approved', 'returned', 'reapproved') NOT NULL;

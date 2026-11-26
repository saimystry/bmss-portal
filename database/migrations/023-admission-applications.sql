CREATE TABLE admission_applications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NULL,
    full_name VARCHAR(180) NOT NULL,
    contact_name VARCHAR(180) NULL,
    contact_phone VARCHAR(40) NULL,
    status ENUM('inquiry','applied','review','accepted','waitlisted','closed','enrolled') NOT NULL DEFAULT 'inquiry',
    profile JSON NOT NULL,
    registration_amount_minor INT UNSIGNED NULL,
    registration_method ENUM('office','bank_transfer','on_challan') NULL,
    registration_reference VARCHAR(100) NULL,
    registration_recorded_by BIGINT UNSIGNED NULL,
    student_id BIGINT UNSIGNED NULL,
    provisional_until DATE NULL,
    provisional_reason VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_application_status (academic_year_id, status, id),
    UNIQUE KEY uq_application_student (student_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years (id),
    FOREIGN KEY (section_id) REFERENCES sections (id),
    FOREIGN KEY (student_id) REFERENCES students (id),
    FOREIGN KEY (created_by) REFERENCES users (id),
    FOREIGN KEY (registration_recorded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE admission_application_documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(120) NOT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    state ENUM('missing','received','verified') NOT NULL DEFAULT 'missing',
    verified_by BIGINT UNSIGNED NULL,
    verified_at DATETIME NULL,
    UNIQUE KEY uq_application_document (application_id, title),
    FOREIGN KEY (application_id) REFERENCES admission_applications (id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE admission_fee_challans MODIFY COLUMN enrollment_id BIGINT UNSIGNED NULL;
ALTER TABLE admission_fee_challans ADD COLUMN application_id BIGINT UNSIGNED NULL;
ALTER TABLE admission_fee_challans ADD CONSTRAINT uq_admission_challan_application UNIQUE (application_id), ADD CONSTRAINT fk_admission_challan_application FOREIGN KEY (application_id) REFERENCES admission_applications (id);
CREATE TABLE user_workspace_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role ENUM('admission_officer','accounts','hr') NOT NULL,
    PRIMARY KEY (user_id, role),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    reviewer_id BIGINT UNSIGNED NULL,
    FOREIGN KEY (reviewer_id) REFERENCES users (id)
) ENGINE=InnoDB;
INSERT IGNORE INTO payroll_settings (id) VALUES (1);
CREATE TABLE staff_salary_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    effective_month DATE NOT NULL,
    salary_minor INT UNSIGNED NOT NULL,
    note VARCHAR(500) NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_salary_month (user_id,effective_month),
    FOREIGN KEY (user_id) REFERENCES users (id),
    FOREIGN KEY (recorded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE payroll_batches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    period DATE NOT NULL UNIQUE,
    state ENUM('draft','submitted','returned','approved') NOT NULL DEFAULT 'draft',
    prepared_by BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    submitted_by BIGINT UNSIGNED NULL,
    submitted_at DATETIME NULL,
    reviewed_at DATETIME NULL,
    review_note VARCHAR(500) NULL,
    FOREIGN KEY (prepared_by) REFERENCES users (id),
    FOREIGN KEY (reviewer_id) REFERENCES users (id),
    FOREIGN KEY (submitted_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE payroll_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    employee_name VARCHAR(150) NOT NULL,
    employee_number VARCHAR(80) NULL,
    base_minor INT UNSIGNED NOT NULL,
    allowance_minor INT UNSIGNED NOT NULL DEFAULT 0,
    deduction_minor INT UNSIGNED NOT NULL DEFAULT 0,
    tax_minor INT UNSIGNED NOT NULL DEFAULT 0,
    advance_minor INT UNSIGNED NOT NULL DEFAULT 0,
    attendance_minor INT UNSIGNED NOT NULL DEFAULT 0,
    net_minor INT UNSIGNED NOT NULL,
    paid_on DATE NULL,
    payment_reference VARCHAR(100) NULL,
    paid_by BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_payroll_batch_employee (batch_id,user_id),
    FOREIGN KEY (batch_id) REFERENCES payroll_batches (id),
    FOREIGN KEY (user_id) REFERENCES users (id),
    FOREIGN KEY (paid_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

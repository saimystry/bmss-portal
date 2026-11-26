CREATE TABLE monthly_fee_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    due_day TINYINT UNSIGNED NOT NULL DEFAULT 9,
    annual_charge_month TINYINT UNSIGNED NULL,
    auto_generate TINYINT(1) NOT NULL DEFAULT 0,
    CHECK (due_day BETWEEN 1 AND 28),
    CHECK (annual_charge_month BETWEEN 1 AND 12)
) ENGINE=InnoDB;
INSERT IGNORE INTO monthly_fee_settings (id) VALUES (1);
CREATE TABLE monthly_fee_rates (
    academic_year_id BIGINT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    tuition_minor INT UNSIGNED NOT NULL,
    annual_minor INT UNSIGNED NOT NULL DEFAULT 0,
    ict_minor INT UNSIGNED NOT NULL DEFAULT 0,
    lms_minor INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (academic_year_id,class_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years (id),
    FOREIGN KEY (class_id) REFERENCES classes (id)
) ENGINE=InnoDB;
CREATE TABLE fee_voucher_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    html_content MEDIUMTEXT NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE monthly_fee_vouchers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    period DATE NOT NULL,
    issued_on DATE NOT NULL,
    due_on DATE NOT NULL,
    student_name VARCHAR(180) NOT NULL,
    father_name VARCHAR(180) NULL,
    admission_number VARCHAR(80) NOT NULL,
    class_name VARCHAR(120) NOT NULL,
    section_name VARCHAR(120) NOT NULL,
    consumer_number VARCHAR(80) NULL,
    bill_number VARCHAR(100) NULL,
    tuition_minor INT UNSIGNED NOT NULL,
    annual_minor INT UNSIGNED NOT NULL DEFAULT 0,
    ict_minor INT UNSIGNED NOT NULL DEFAULT 0,
    lms_minor INT UNSIGNED NOT NULL DEFAULT 0,
    arrears_minor INT UNSIGNED NOT NULL DEFAULT 0,
    adjustment_minor INT NOT NULL DEFAULT 0,
    fine_minor INT UNSIGNED NOT NULL DEFAULT 0,
    total_minor INT UNSIGNED NOT NULL,
    paid_minor INT UNSIGNED NOT NULL DEFAULT 0,
    template_id BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_monthly_voucher_student_period (student_id,period),
    KEY idx_monthly_voucher_period (period,id),
    CONSTRAINT ck_monthly_voucher_balance CHECK (paid_minor <= total_minor),
    FOREIGN KEY (student_id) REFERENCES students (id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years (id),
    FOREIGN KEY (template_id) REFERENCES fee_voucher_templates (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE monthly_fee_payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    voucher_id BIGINT UNSIGNED NOT NULL,
    amount_minor INT UNSIGNED NOT NULL,
    method ENUM('one_bill','bank_receipt','bank_transfer') NOT NULL,
    reference VARCHAR(100) NOT NULL,
    paid_on DATE NOT NULL,
    verified_by BIGINT UNSIGNED NOT NULL,
    verified_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_monthly_fee_payment_ref (voucher_id,reference),
    FOREIGN KEY (voucher_id) REFERENCES monthly_fee_vouchers (id),
    FOREIGN KEY (verified_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE admission_fee_payments ADD COLUMN method ENUM('one_bill','bank_receipt','bank_transfer') NULL;
CREATE TABLE one_bill_payment_references (
    reference_key CHAR(64) PRIMARY KEY,
    reference VARCHAR(100) NOT NULL,
    voucher_type ENUM('monthly','admission') NOT NULL,
    voucher_id BIGINT UNSIGNED NOT NULL,
    verified_by BIGINT UNSIGNED NOT NULL,
    verified_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE payroll_settings ADD COLUMN auto_day TINYINT UNSIGNED NULL;
ALTER TABLE payroll_settings ADD COLUMN auto_preparer_id BIGINT UNSIGNED NULL;
ALTER TABLE payroll_settings ADD CONSTRAINT fk_payroll_auto_preparer FOREIGN KEY (auto_preparer_id) REFERENCES users(id);
CREATE TABLE payroll_recurring_adjustments (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    allowance_minor INT UNSIGNED NOT NULL DEFAULT 0,
    deduction_minor INT UNSIGNED NOT NULL DEFAULT 0,
    tax_minor INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE accounts_automation_status (
    job ENUM('vouchers','payroll') PRIMARY KEY,
    outcome ENUM('completed','skipped','failed') NOT NULL,
    details VARCHAR(500) NOT NULL,
    checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fee_plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    revision CHAR(32) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE fee_plan_rates (
    plan_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    period DATE NOT NULL,
    rate_kind ENUM('default','month') NOT NULL,
    fees JSON NOT NULL,
    revision CHAR(32) NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (plan_id,academic_year_id,period,rate_kind),
    FOREIGN KEY (plan_id) REFERENCES fee_plans(id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE student_fee_plan_assignments (
    student_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    effective_from DATE NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    revision CHAR(32) NOT NULL,
    assigned_by BIGINT UNSIGNED NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id,academic_year_id,effective_from),
    FOREIGN KEY (student_id) REFERENCES students(id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    FOREIGN KEY (plan_id) REFERENCES fee_plans(id),
    FOREIGN KEY (assigned_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE student_fee_bills ADD COLUMN fee_plan_id BIGINT UNSIGNED NULL;
ALTER TABLE student_fee_bills ADD COLUMN fee_plan_code VARCHAR(40) NULL;
ALTER TABLE student_fee_bills ADD COLUMN fee_plan_name VARCHAR(180) NULL;
ALTER TABLE student_fee_bills ADD COLUMN fee_plan_rate_revision CHAR(32) NULL;
ALTER TABLE student_fee_bills ADD COLUMN fee_plan_assignment_revision CHAR(32) NULL;
ALTER TABLE student_fee_bills ADD CONSTRAINT fk_bill_fee_plan FOREIGN KEY (fee_plan_id) REFERENCES fee_plans(id);

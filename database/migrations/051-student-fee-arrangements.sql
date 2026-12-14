CREATE TABLE student_fee_discounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    component VARCHAR(20) NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NULL,
    kind ENUM('fixed','percent') NOT NULL,
    value_minor INT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    KEY idx_discount_student_year (student_id,academic_year_id,component,starts_on),
    FOREIGN KEY (student_id) REFERENCES students(id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE student_fee_installment_plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    component VARCHAR(20) NOT NULL,
    source_period DATE NOT NULL,
    charge_key VARCHAR(80) NOT NULL,
    gross_minor INT UNSIGNED NOT NULL,
    discount_minor INT UNSIGNED NOT NULL,
    installments JSON NOT NULL,
    reason VARCHAR(500) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_student_installment_charge (student_id,charge_key),
    KEY idx_installment_student_year (student_id,academic_year_id),
    FOREIGN KEY (student_id) REFERENCES students(id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

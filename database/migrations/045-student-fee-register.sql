CREATE TABLE student_fee_bills (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 academic_year_id BIGINT UNSIGNED NOT NULL,
 period DATE NOT NULL,
 due_on DATE NOT NULL,
 items JSON NOT NULL,
 total_minor BIGINT UNSIGNED NOT NULL,
 paid_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
 fine_minor INT UNSIGNED NOT NULL DEFAULT 0,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_student_fee_period (student_id,period),
 FOREIGN KEY (student_id) REFERENCES students(id),
 FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
 FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE student_fee_claims (
 student_id BIGINT UNSIGNED NOT NULL,
 charge_key VARCHAR(80) NOT NULL,
 bill_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (student_id,charge_key),
 FOREIGN KEY (student_id) REFERENCES students(id),
 FOREIGN KEY (bill_id) REFERENCES student_fee_bills(id)
) ENGINE=InnoDB;
CREATE TABLE student_fee_receipts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 student_id BIGINT UNSIGNED NOT NULL,
 amount_minor BIGINT UNSIGNED NOT NULL,
 paid_on DATE NOT NULL,
 method VARCHAR(30) NOT NULL,
 reference VARCHAR(150) NULL,
 request_key CHAR(32) NOT NULL UNIQUE,
 evidence_mime VARCHAR(40) NOT NULL,
 evidence_blob MEDIUMBLOB NOT NULL,
 allocations JSON NOT NULL,
 recorded_by BIGINT UNSIGNED NOT NULL,
 recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reversed_by BIGINT UNSIGNED NULL,
 reversed_at DATETIME NULL,
 reversal_reason VARCHAR(1000) NULL,
 FOREIGN KEY (student_id) REFERENCES students(id),
 FOREIGN KEY (recorded_by) REFERENCES users(id),
 FOREIGN KEY (reversed_by) REFERENCES users(id),
 KEY idx_student_fee_receipts (student_id,id)
) ENGINE=InnoDB;

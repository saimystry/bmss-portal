ALTER TABLE student_fee_installment_plans ADD COLUMN origin_bill_id BIGINT UNSIGNED NULL;
ALTER TABLE student_fee_installment_plans ADD CONSTRAINT fk_installment_origin_bill FOREIGN KEY (origin_bill_id) REFERENCES student_fee_bills(id);
ALTER TABLE student_fee_bills ADD COLUMN retained_fine_minor INT UNSIGNED NOT NULL DEFAULT 0;

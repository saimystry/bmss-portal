ALTER TABLE admission_fee_challans ADD COLUMN consumer_number VARCHAR(80) NULL;
ALTER TABLE admission_fee_challans ADD COLUMN bill_number VARCHAR(100) NULL;
ALTER TABLE admission_fee_challans ADD COLUMN template_id BIGINT UNSIGNED NULL;
ALTER TABLE admission_fee_challans ADD CONSTRAINT fk_admission_voucher_template FOREIGN KEY (template_id) REFERENCES fee_voucher_templates (id);

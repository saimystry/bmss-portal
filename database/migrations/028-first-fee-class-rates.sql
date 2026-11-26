ALTER TABLE monthly_fee_rates ADD COLUMN admission_minor INT UNSIGNED NULL;
ALTER TABLE monthly_fee_rates ADD COLUMN security_minor INT UNSIGNED NULL;
ALTER TABLE admission_fee_challans ADD COLUMN tuition_period DATE NULL;

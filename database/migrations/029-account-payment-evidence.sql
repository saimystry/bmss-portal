ALTER TABLE admission_fee_payments ADD COLUMN evidence_mime VARCHAR(30) NULL;
ALTER TABLE admission_fee_payments ADD COLUMN evidence_blob MEDIUMBLOB NULL;
ALTER TABLE monthly_fee_payments ADD COLUMN evidence_mime VARCHAR(30) NULL;
ALTER TABLE monthly_fee_payments ADD COLUMN evidence_blob MEDIUMBLOB NULL;

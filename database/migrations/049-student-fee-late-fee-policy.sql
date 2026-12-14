ALTER TABLE student_fee_bills ADD COLUMN late_fee_policy_minor INT UNSIGNED NULL;
ALTER TABLE one_bill_payment_references MODIFY COLUMN voucher_type ENUM('monthly','admission','student_fee') NOT NULL;

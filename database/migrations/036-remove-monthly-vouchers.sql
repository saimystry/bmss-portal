DROP TABLE IF EXISTS monthly_fee_payments;
DROP TABLE IF EXISTS monthly_fee_vouchers;
DROP TABLE IF EXISTS monthly_fee_settings;

DELETE FROM accounts_automation_status WHERE job = 'vouchers';
ALTER TABLE accounts_automation_status
    MODIFY job ENUM('payroll') NOT NULL;

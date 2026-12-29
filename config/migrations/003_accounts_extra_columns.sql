ALTER TABLE accounts
    ADD COLUMN account_number VARCHAR(80) DEFAULT '' AFTER account_type,
    ADD COLUMN opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER account_number;

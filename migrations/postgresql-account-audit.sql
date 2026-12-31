ALTER TABLE account_role_audit RENAME TO account_audit;

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 6) NOT VALID;
UPDATE account_schema SET version = 6;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

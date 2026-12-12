CREATE TABLE account_role_audit (
    id UUID PRIMARY KEY,
    evidence JSONB NOT NULL CHECK (jsonb_typeof(evidence) = 'object' AND evidence->>'id' IS NOT DISTINCT FROM id::text)
);

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 4) NOT VALID;
UPDATE account_schema SET version = 4;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

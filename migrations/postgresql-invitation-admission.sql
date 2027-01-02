LOCK TABLE account_write_fence IN EXCLUSIVE MODE;

CREATE TABLE account_invitation_grant (
    user_id TEXT PRIMARY KEY REFERENCES account_user(id)
);

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 8) NOT VALID;
UPDATE account_schema SET version = 8;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

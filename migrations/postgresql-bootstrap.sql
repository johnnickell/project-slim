LOCK TABLE account_write_fence IN EXCLUSIVE MODE;

ALTER TABLE account_role DROP CONSTRAINT account_role_check;
ALTER TABLE account_role ADD CHECK (
    (NOT managed OR name IN ('ROLE_USER', 'ROLE_SUPER_ADMIN')) AND (managed OR name <> 'ROLE_SUPER_ADMIN')
);
ALTER TABLE account_user ADD COLUMN additional_role_id TEXT REFERENCES account_role(id);
ALTER TABLE account_user ADD CHECK (additional_role_id IS NULL OR additional_role_id <> role_id);
ALTER TABLE account_activation_grant ADD COLUMN bootstrap SMALLINT NOT NULL DEFAULT 0 CHECK (bootstrap IN (0, 1));

-- No foreign keys: this record closes bootstrap even when the original User and grant no longer exist.
CREATE TABLE account_bootstrap_evidence (
    singleton BIGINT PRIMARY KEY CHECK (singleton = 1),
    system_id TEXT NOT NULL,
    user_id TEXT NOT NULL,
    activation_delivery_id TEXT NOT NULL,
    occurred_at TIMESTAMPTZ NOT NULL
);

-- Preserve the first admin's existing explicit permissions without granting them to other holders of either Role.
CREATE TRIGGER account_bootstrap_owned_session_permissions
    AFTER INSERT ON account_bootstrap_evidence FOR EACH ROW EXECUTE FUNCTION grant_first_admin_sessions();
CREATE TRIGGER account_bootstrap_catalog_reads
    AFTER INSERT ON account_bootstrap_evidence FOR EACH ROW EXECUTE FUNCTION grant_first_admin_catalog_reads();
CREATE TRIGGER account_bootstrap_role_writes
    AFTER INSERT ON account_bootstrap_evidence FOR EACH ROW EXECUTE FUNCTION grant_first_admin_role_writes();

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 7) NOT VALID;
UPDATE account_schema SET version = 7;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

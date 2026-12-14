LOCK TABLE account_write_fence IN EXCLUSIVE MODE;

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 5) NOT VALID;
UPDATE account_schema SET version = 5;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

ALTER TABLE account_catalog_read_grant DROP CONSTRAINT account_catalog_read_grant_permission_check;
ALTER TABLE account_catalog_read_grant ADD CHECK (permission IN ('READ_ROLES', 'READ_PERMISSIONS', 'READ_USERS'));

INSERT INTO account_permission (id, name, tier, managed) VALUES
    ('07e382af-6057-4fb5-9016-fbddff21fc85', 'READ_USERS', 'SUPER_ADMIN_ONLY', TRUE);

INSERT INTO account_catalog_read_grant (user_id, permission)
SELECT user_id, 'READ_USERS' FROM account_first_admin;

CREATE OR REPLACE FUNCTION grant_first_admin_catalog_reads() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO account_catalog_read_grant (user_id, permission)
    VALUES (NEW.user_id, 'READ_ROLES'), (NEW.user_id, 'READ_PERMISSIONS'), (NEW.user_id, 'READ_USERS');
    RETURN NEW;
END;
$$;

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 2) NOT VALID;
UPDATE account_schema SET version = 2;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

ALTER TABLE account_role DROP CONSTRAINT account_role_name_check;
ALTER TABLE account_role ADD COLUMN managed BOOLEAN NOT NULL DEFAULT TRUE;
ALTER TABLE account_role ADD CHECK (managed = (name = 'ROLE_SUPER_ADMIN'));

CREATE TABLE account_permission (
    id TEXT PRIMARY KEY,
    name TEXT UNIQUE NOT NULL,
    tier TEXT NOT NULL CHECK (tier IN ('ADMIN_SAFE', 'SUPER_ADMIN_ONLY')),
    managed BOOLEAN NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT transaction_timestamp()
);

INSERT INTO account_permission (id, name, tier, managed) VALUES
    ('07e382af-6057-4fb5-9016-fbddff21fc81', 'READ_OWN_SESSIONS', 'ADMIN_SAFE', TRUE),
    ('07e382af-6057-4fb5-9016-fbddff21fc82', 'DELETE_OWN_SESSIONS', 'ADMIN_SAFE', TRUE),
    ('07e382af-6057-4fb5-9016-fbddff21fc83', 'READ_ROLES', 'SUPER_ADMIN_ONLY', TRUE),
    ('07e382af-6057-4fb5-9016-fbddff21fc84', 'READ_PERMISSIONS', 'SUPER_ADMIN_ONLY', TRUE);

CREATE TABLE account_role_permission (
    role_id TEXT NOT NULL REFERENCES account_role(id),
    permission_id TEXT NOT NULL REFERENCES account_permission(id),
    PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE account_catalog_read_grant (
    user_id TEXT NOT NULL REFERENCES account_user(id),
    permission TEXT NOT NULL CHECK (permission IN ('READ_ROLES', 'READ_PERMISSIONS')),
    PRIMARY KEY (user_id, permission)
);

INSERT INTO account_catalog_read_grant (user_id, permission)
SELECT user_id, permission FROM account_first_admin CROSS JOIN (VALUES ('READ_ROLES'), ('READ_PERMISSIONS')) AS grants(permission);

CREATE FUNCTION grant_first_admin_catalog_reads() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO account_catalog_read_grant (user_id, permission)
    VALUES (NEW.user_id, 'READ_ROLES'), (NEW.user_id, 'READ_PERMISSIONS');
    RETURN NEW;
END;
$$;

CREATE TRIGGER account_first_admin_catalog_reads
    AFTER INSERT ON account_first_admin FOR EACH ROW EXECUTE FUNCTION grant_first_admin_catalog_reads();

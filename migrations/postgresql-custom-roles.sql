-- Serialize the upgrade with existing account writers before granting new authority.
LOCK TABLE account_write_fence IN EXCLUSIVE MODE;

ALTER TABLE account_schema DROP CONSTRAINT account_schema_version_check;
ALTER TABLE account_schema ADD CHECK (version = 3) NOT VALID;
UPDATE account_schema SET version = 3;
ALTER TABLE account_schema VALIDATE CONSTRAINT account_schema_version_check;

CREATE TABLE account_retired_role (
    id TEXT PRIMARY KEY
);

CREATE TABLE account_role_write_grant (
    user_id TEXT NOT NULL REFERENCES account_user(id),
    permission TEXT NOT NULL CHECK (permission IN (
        'CREATE_ROLES', 'UPDATE_ROLES', 'DELETE_ROLES', 'MANAGE_ROLE_PERMISSIONS'
    )),
    PRIMARY KEY (user_id, permission)
);

INSERT INTO account_role_write_grant (user_id, permission)
SELECT user_id, permission FROM account_first_admin
CROSS JOIN (VALUES
    ('CREATE_ROLES'), ('UPDATE_ROLES'), ('DELETE_ROLES'), ('MANAGE_ROLE_PERMISSIONS')
) AS grants(permission);

CREATE FUNCTION grant_first_admin_role_writes() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO account_role_write_grant (user_id, permission)
    VALUES (NEW.user_id, 'CREATE_ROLES'), (NEW.user_id, 'UPDATE_ROLES'),
           (NEW.user_id, 'DELETE_ROLES'), (NEW.user_id, 'MANAGE_ROLE_PERMISSIONS');
    RETURN NEW;
END;
$$;

CREATE TRIGGER account_first_admin_role_writes
    AFTER INSERT ON account_first_admin FOR EACH ROW EXECUTE FUNCTION grant_first_admin_role_writes();

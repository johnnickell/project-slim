-- This backfill belongs only to the shipped SQLite import, never to a PostgreSQL upgrade.
INSERT INTO account_catalog_read_grant (user_id, permission)
SELECT user_id, permission FROM account_first_admin
CROSS JOIN (VALUES ('READ_ROLES'), ('READ_PERMISSIONS'), ('READ_USERS')) AS grants(permission);

INSERT INTO account_role_write_grant (user_id, permission)
SELECT user_id, permission FROM account_first_admin
CROSS JOIN (VALUES
    ('CREATE_ROLES'), ('UPDATE_ROLES'), ('DELETE_ROLES'), ('MANAGE_ROLE_PERMISSIONS')
) AS grants(permission);

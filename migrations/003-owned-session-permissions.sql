CREATE TABLE account_owned_session_permission (
    user_id TEXT NOT NULL REFERENCES account_user(id),
    permission TEXT NOT NULL CHECK (permission IN ('READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS')),
    PRIMARY KEY (user_id, permission)
);

-- Backfill the originally claimed account, not every holder of a role.
INSERT INTO account_owned_session_permission (user_id, permission)
SELECT user_id, 'READ_OWN_SESSIONS' FROM account_first_admin
UNION ALL
SELECT user_id, 'DELETE_OWN_SESSIONS' FROM account_first_admin;

CREATE TRIGGER account_first_admin_owned_session_permissions AFTER INSERT ON account_first_admin
BEGIN
    INSERT INTO account_owned_session_permission (user_id, permission)
    VALUES (NEW.user_id, 'READ_OWN_SESSIONS'), (NEW.user_id, 'DELETE_OWN_SESSIONS');
END;

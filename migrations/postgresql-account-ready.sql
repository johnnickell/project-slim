-- Import copies the existing grants before this trigger can issue grants on future claims.
CREATE TRIGGER account_first_admin_owned_session_permissions
    AFTER INSERT ON account_first_admin FOR EACH ROW EXECUTE FUNCTION grant_first_admin_sessions();
INSERT INTO account_schema (version) VALUES (1);

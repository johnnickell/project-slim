-- Applied inside the account migration transaction.
CREATE TABLE account_role (
    id TEXT PRIMARY KEY NOT NULL,
    name TEXT UNIQUE NOT NULL CHECK (name = 'ROLE_SUPER_ADMIN'),
    revision TEXT UNIQUE NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
) STRICT;

CREATE TABLE account_user (
    id TEXT PRIMARY KEY NOT NULL,
    email TEXT NOT NULL,
    canonical_email TEXT UNIQUE NOT NULL,
    state TEXT NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    password_hash TEXT,
    authentication_version INTEGER NOT NULL CHECK (authentication_version > 0),
    authentication_revision INTEGER NOT NULL CHECK (authentication_revision >= 0),
    assignment_revision INTEGER NOT NULL CHECK (assignment_revision >= 0),
    canonical_email_revision INTEGER NOT NULL CHECK (canonical_email_revision >= 0),
    role_id TEXT NOT NULL REFERENCES account_role(id)
) STRICT;

CREATE TABLE account_first_admin (
    singleton INTEGER PRIMARY KEY CHECK (singleton = 1),
    user_id TEXT NOT NULL REFERENCES account_user(id)
) STRICT;

CREATE TABLE account_refresh_session (
    id TEXT PRIMARY KEY NOT NULL,
    user_id TEXT NOT NULL,
    digest TEXT UNIQUE NOT NULL,
    created_at TEXT NOT NULL,
    last_activity_at TEXT NOT NULL,
    idle_expires_at TEXT NOT NULL,
    absolute_expires_at TEXT NOT NULL,
    authentication_version INTEGER NOT NULL CHECK (authentication_version > 0),
    remembered INTEGER NOT NULL CHECK (remembered IN (0, 1)),
    revision INTEGER NOT NULL CHECK (revision >= 0),
    revoked INTEGER NOT NULL CHECK (revoked IN (0, 1))
) STRICT;

CREATE INDEX account_refresh_session_user ON account_refresh_session(user_id, created_at, id);

CREATE TABLE account_refresh_history (
    session_id TEXT NOT NULL REFERENCES account_refresh_session(id),
    revision INTEGER NOT NULL CHECK (revision > 0),
    digest TEXT UNIQUE NOT NULL,
    PRIMARY KEY (session_id, revision)
) STRICT;

CREATE TABLE account_activation_grant (
    sequence INTEGER PRIMARY KEY,
    id TEXT UNIQUE NOT NULL,
    user_id TEXT NOT NULL,
    origin TEXT NOT NULL,
    digest TEXT UNIQUE NOT NULL CHECK (length(digest) = 64),
    expires_at TEXT NOT NULL,
    consumed_at TEXT,
    revoked_at TEXT,
    revision INTEGER NOT NULL CHECK (revision >= 0),
    delivery_id TEXT UNIQUE NOT NULL,
    email TEXT NOT NULL,
    ciphertext TEXT,
    status TEXT NOT NULL,
    due_at TEXT NOT NULL,
    claim_token TEXT,
    claimed_at TEXT,
    lease_until TEXT,
    attempts INTEGER NOT NULL CHECK (attempts >= 0),
    last_attempt_at TEXT,
    last_outcome_at TEXT,
    last_failure TEXT,
    CHECK (consumed_at IS NULL OR revoked_at IS NULL)
) STRICT;

CREATE INDEX account_activation_grant_user ON account_activation_grant(user_id, sequence DESC);

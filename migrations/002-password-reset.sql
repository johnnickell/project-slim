CREATE TABLE account_password_reset (
    sequence INTEGER PRIMARY KEY,
    id TEXT UNIQUE NOT NULL,
    user_id TEXT NOT NULL REFERENCES account_user(id),
    authentication_version INTEGER NOT NULL CHECK (authentication_version > 0),
    canonical_email_revision INTEGER NOT NULL CHECK (canonical_email_revision >= 0),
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

CREATE INDEX account_password_reset_user ON account_password_reset(user_id, sequence DESC);

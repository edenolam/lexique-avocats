CREATE TABLE directory_claims (
    id INTEGER PRIMARY KEY,
    profile TEXT NOT NULL,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected','revoked')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    verification_code TEXT,
    reviewed_by INTEGER REFERENCES users(id),
    reviewed_at TEXT,
    phone TEXT,
    email TEXT,
    website TEXT,
    edited_at TEXT
);
CREATE UNIQUE INDEX directory_owner ON directory_claims(profile) WHERE status='approved';
CREATE UNIQUE INDEX directory_request ON directory_claims(user_id,profile) WHERE status IN ('pending','approved');
CREATE INDEX directory_review ON directory_claims(status,profile);
CREATE TABLE hidden_directory_contacts (profile TEXT PRIMARY KEY, hidden_by INTEGER NOT NULL REFERENCES users(id));

CREATE TABLE directory_contact_reports (
    profile TEXT PRIMARY KEY,
    reported_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

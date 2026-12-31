-- Only fingerprints and review metadata survive replacement of the OSM snapshot.
CREATE TABLE firm_contact_reviews (
    office TEXT PRIMARY KEY,
    proposal TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('approved','rejected','blocked')),
    reviewer INTEGER REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

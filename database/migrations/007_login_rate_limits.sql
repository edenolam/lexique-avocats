CREATE TABLE login_rate_limits (
    identifier VARCHAR(64) PRIMARY KEY,
    attempts INTEGER NOT NULL,
    window_started_at INTEGER NOT NULL
);

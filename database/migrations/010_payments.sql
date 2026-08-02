CREATE TABLE payments (
 id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE,
 provider VARCHAR(40) NOT NULL, provider_reference VARCHAR(150) NOT NULL UNIQUE,
 amount_cents INTEGER NOT NULL, currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
 status VARCHAR(20) NOT NULL CHECK(status IN ('pending','succeeded','failed','refunded')),
 idempotency_key VARCHAR(100) NOT NULL UNIQUE, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(appointment_id) REFERENCES appointments(id)
);
CREATE TABLE payment_webhook_events (
 event_id VARCHAR(150) PRIMARY KEY, provider VARCHAR(40) NOT NULL,
 received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

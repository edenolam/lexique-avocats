CREATE TABLE appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_user_id INTEGER NOT NULL,
    lawyer_id INTEGER NOT NULL,
    consultation_service_id INTEGER NOT NULL,
    mode VARCHAR(20) NOT NULL CHECK (mode IN ('video', 'in_person')),
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    price_cents INTEGER NOT NULL,
    status VARCHAR(20) NOT NULL CHECK (status IN ('confirmed', 'cancelled', 'completed', 'no_show')),
    cancellation_reason VARCHAR(255),
    cancelled_at DATETIME,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_user_id) REFERENCES users(id),
    FOREIGN KEY (lawyer_id) REFERENCES lawyers(id),
    FOREIGN KEY (consultation_service_id) REFERENCES consultation_services(id)
);

CREATE UNIQUE INDEX idx_appointments_unique_active_start
    ON appointments(lawyer_id, start_at)
    WHERE status = 'confirmed';
CREATE INDEX idx_appointments_lawyer_period ON appointments(lawyer_id, start_at, end_at, status);
CREATE INDEX idx_appointments_client ON appointments(client_user_id, start_at);

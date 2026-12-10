CREATE TABLE IF NOT EXISTS login_failure_events (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    email VARCHAR(190) NOT NULL,
    created_at INTEGER NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_login_failure_events_email ON login_failure_events (email, created_at);
CREATE INDEX idx_login_failure_events_ip ON login_failure_events (ip, created_at);

INSERT INTO login_failure_events (ip, email, created_at)
SELECT ip, email, created_at FROM login_attempts;

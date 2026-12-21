CREATE TABLE IF NOT EXISTS sso_permission_catalog_nonce (
    broker_id VARCHAR(64) NOT NULL,
    nonce CHAR(32) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (broker_id, nonce),
    KEY idx_sso_catalog_nonce_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

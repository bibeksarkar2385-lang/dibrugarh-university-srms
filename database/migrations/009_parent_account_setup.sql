-- Add a one-time, short-lived password setup path for newly provisioned parents.
CREATE TABLE parent_account_setup_tokens (
    token_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash BINARY(32) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_id),
    UNIQUE KEY uq_parent_setup_token_hash (token_hash),
    KEY idx_parent_setup_user_expiry (user_id, expires_at, used_at),
    CONSTRAINT fk_parent_setup_user
        FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_parent_setup_creator
        FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO schema_migrations (version, description)
VALUES (
    '009_parent_account_setup',
    'Short-lived single-use password setup tokens for newly provisioned Parent accounts'
);

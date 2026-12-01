-- ==========================================================
-- SRMS MIGRATION 001
-- Authentication foundation and account security
-- Database: srms_hostel_management
-- ==========================================================

-- 1. Migration tracking
CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Widen username to support registered email addresses
ALTER TABLE users
    MODIFY COLUMN username VARCHAR(150) NOT NULL;

-- 3. Add authentication security fields
ALTER TABLE users
    ADD COLUMN must_change_password TINYINT(1)
        NOT NULL DEFAULT 1
        AFTER is_active,
    ADD COLUMN password_changed_at DATETIME NULL
        AFTER must_change_password,
    ADD COLUMN last_login_at DATETIME NULL
        AFTER password_changed_at,
    ADD COLUMN failed_login_attempts INT UNSIGNED
        NOT NULL DEFAULT 0
        AFTER last_login_at,
    ADD COLUMN locked_until DATETIME NULL
        AFTER failed_login_attempts;

-- 4. Add Associate Chief Warden role
INSERT INTO roles (role_name, description)
VALUES (
    'ASSOCIATE_CHIEF_WARDEN',
    'University-level assistant chief warden and hostel oversight'
);

-- 5. Record migration
INSERT INTO schema_migrations (version, description)
VALUES (
    '001_authentication_security',
    'Authentication security fields and Associate Chief Warden role'
);

-- ==========================================================
-- END MIGRATION 001
-- ==========================================================

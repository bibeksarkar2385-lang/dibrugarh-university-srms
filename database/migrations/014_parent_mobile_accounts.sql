-- SRMS MIGRATION 014
-- Canonical Parent mobile login and duplicate-account protection.
-- Production backup verified before preparation:
-- database/backups/srms_before_repair_20261130.sql
--
-- Safe to rerun. Existing phone values and passwords are preserved. Active
-- Parent usernames use the canonical mobile; unsupported phones remain NULL.

DELIMITER $$

DROP PROCEDURE IF EXISTS srms_migrate_parent_mobile_accounts$$
CREATE PROCEDURE srms_migrate_parent_mobile_accounts()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'parents'
          AND column_name = 'normalized_phone'
    ) THEN
        ALTER TABLE parents
            ADD COLUMN normalized_phone CHAR(10) NULL AFTER phone;
    END IF;

    UPDATE parents
    SET normalized_phone = CASE
        WHEN REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '')
             REGEXP '^91[6-9][0-9]{9}$'
            THEN RIGHT(REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', ''), 10)
        WHEN REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '')
             REGEXP '^0[6-9][0-9]{9}$'
            THEN RIGHT(REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', ''), 10)
        WHEN REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '')
             REGEXP '^[6-9][0-9]{9}$'
            THEN REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '')
        ELSE NULL
    END;

    IF EXISTS (
        SELECT normalized_phone
        FROM parents
        WHERE normalized_phone IS NOT NULL
        GROUP BY normalized_phone
        HAVING COUNT(*) > 1
        LIMIT 1
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Duplicate normalized Parent mobile numbers exist. Resolve them before applying migration 014.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM parents parent
        INNER JOIN users parent_user ON parent_user.user_id = parent.user_id
        INNER JOIN user_roles parent_role_link ON parent_role_link.user_id = parent_user.user_id
        INNER JOIN roles parent_role ON parent_role.role_id = parent_role_link.role_id
             AND parent_role.role_name = 'PARENT'
        INNER JOIN users conflicting_user
             ON conflicting_user.username = parent.normalized_phone
            AND conflicting_user.user_id <> parent_user.user_id
        WHERE parent.status = 'ACTIVE'
          AND parent_user.is_active = 1
          AND parent.normalized_phone IS NOT NULL
        LIMIT 1
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'An active Parent mobile conflicts with another login username. Resolve it before applying migration 014.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'parents'
          AND index_name = 'uq_parents_normalized_phone'
    ) THEN
        ALTER TABLE parents
            ADD UNIQUE KEY uq_parents_normalized_phone (normalized_phone);
    END IF;

    UPDATE users active_parent_user
    INNER JOIN parents parent ON parent.user_id = active_parent_user.user_id
    INNER JOIN user_roles parent_role_link ON parent_role_link.user_id = active_parent_user.user_id
    INNER JOIN roles parent_role ON parent_role.role_id = parent_role_link.role_id
         AND parent_role.role_name = 'PARENT'
    SET active_parent_user.username = parent.normalized_phone
    WHERE parent.status = 'ACTIVE'
      AND active_parent_user.is_active = 1
      AND parent.normalized_phone IS NOT NULL;

    INSERT IGNORE INTO schema_migrations (version, description)
    VALUES (
        '014_parent_mobile_accounts',
        'Canonical Parent mobile usernames with unique normalized phone lookup'
    );
END$$

CALL srms_migrate_parent_mobile_accounts()$$
DROP PROCEDURE srms_migrate_parent_mobile_accounts$$

DELIMITER ;

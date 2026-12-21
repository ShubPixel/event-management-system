USE event_management;

-- Upgrade an existing v1-v5 Event Management System database.
-- Back up first. Already assigned login details, passwords and passes are preserved.
-- Current installations can rerun this file safely; it adds the events.image_path
-- column and the event_images table while preserving all existing data.
-- New installations should use database.sql instead.

-- Account fields and event photos (includes the former v2-v4 schema changes).
SET @ems_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'roll_number');
SET @ems_upgrade_sql = IF(@ems_column_exists = 0, 'ALTER TABLE users ADD COLUMN roll_number VARCHAR(50) NULL AFTER name', 'SELECT 1');
PREPARE ems_upgrade FROM @ems_upgrade_sql;
EXECUTE ems_upgrade;
DEALLOCATE PREPARE ems_upgrade;

SET @ems_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'college');
SET @ems_upgrade_sql = IF(@ems_column_exists = 0, 'ALTER TABLE users ADD COLUMN college VARCHAR(190) NOT NULL DEFAULT '''' AFTER roll_number', 'SELECT 1');
PREPARE ems_upgrade FROM @ems_upgrade_sql;
EXECUTE ems_upgrade;
DEALLOCATE PREPARE ems_upgrade;

SET @ems_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'photo_path');
SET @ems_upgrade_sql = IF(@ems_column_exists = 0, 'ALTER TABLE users ADD COLUMN photo_path VARCHAR(255) NULL DEFAULT NULL AFTER email', 'SELECT 1');
PREPARE ems_upgrade FROM @ems_upgrade_sql;
EXECUTE ems_upgrade;
DEALLOCATE PREPARE ems_upgrade;

SET @ems_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'event_registrations' AND COLUMN_NAME = 'attendee_name');
SET @ems_upgrade_sql = IF(@ems_column_exists = 0, 'ALTER TABLE event_registrations ADD COLUMN attendee_name VARCHAR(100) NULL AFTER user_id', 'SELECT 1');
PREPARE ems_upgrade FROM @ems_upgrade_sql;
EXECUTE ems_upgrade;
DEALLOCATE PREPARE ems_upgrade;

SET @ems_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'events' AND COLUMN_NAME = 'image_path');
SET @ems_upgrade_sql = IF(@ems_column_exists = 0, 'ALTER TABLE events ADD COLUMN image_path VARCHAR(255) NULL AFTER capacity', 'SELECT 1');
PREPARE ems_upgrade FROM @ems_upgrade_sql;
EXECUTE ems_upgrade;
DEALLOCATE PREPARE ems_upgrade;

-- Give existing accounts a unique temporary login ID. No password is reset.
-- The original demo administrator receives ADMIN001; other IDs use the primary key.
SET @ems_demo_admin_id = (SELECT MIN(id) FROM users WHERE role = 'admin' AND email = 'admin@eventora.test');
SET @ems_demo_roll_free = (SELECT COUNT(*) = 0 FROM users WHERE roll_number = 'ADMIN001');
UPDATE users
SET roll_number = CASE
    WHEN id = @ems_demo_admin_id AND @ems_demo_roll_free = 1 THEN 'ADMIN001'
    WHEN role = 'admin' THEN CONCAT('ADMIN-', id)
    ELSE CONCAT('USER-', id)
END
WHERE roll_number IS NULL OR TRIM(roll_number) = '';

ALTER TABLE users MODIFY COLUMN roll_number VARCHAR(50) NOT NULL;

SET @ems_roll_index_exists = (
    SELECT COUNT(*) FROM (
        SELECT INDEX_NAME FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND NON_UNIQUE = 0
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'roll_number'
    ) AS roll_indexes
);
SET @ems_upgrade_sql = IF(@ems_roll_index_exists = 0,
    'ALTER TABLE users ADD UNIQUE KEY uq_users_roll_number (roll_number)', 'SELECT 1');
PREPARE ems_upgrade FROM @ems_upgrade_sql;
EXECUTE ems_upgrade;
DEALLOCATE PREPARE ems_upgrade;

UPDATE event_registrations r JOIN users u ON u.id = r.user_id
SET r.attendee_name = u.name
WHERE r.attendee_name IS NULL OR r.attendee_name = '';

-- Categories, QR admission and optional email (former v5 changes).
SET @ems_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events' AND COLUMN_NAME='category');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE events ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT ''Community''', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND COLUMN_NAME='pass_token');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD COLUMN pass_token CHAR(64) NULL', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND COLUMN_NAME='pass_code');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD COLUMN pass_code CHAR(12) NULL', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND COLUMN_NAME='checked_in_at');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD COLUMN checked_in_at DATETIME NULL', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND COLUMN_NAME='checked_in_by');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD COLUMN checked_in_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND INDEX_NAME='uq_pass_token');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD UNIQUE KEY uq_pass_token (pass_token)', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND INDEX_NAME='uq_pass_code');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD UNIQUE KEY uq_pass_code (pass_code)', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND INDEX_NAME='idx_registration_status');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD INDEX idx_registration_status (interest_status, event_id)', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND INDEX_NAME='idx_registration_user');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD INDEX idx_registration_user (user_id, interest_status)', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;

SET @ems_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='event_registrations' AND CONSTRAINT_NAME='fk_checkin_admin');
SET @ems_sql = IF(@ems_exists=0, 'ALTER TABLE event_registrations ADD CONSTRAINT fk_checkin_admin FOREIGN KEY (checked_in_by) REFERENCES users(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE ems_stmt FROM @ems_sql; EXECUTE ems_stmt; DEALLOCATE PREPARE ems_stmt;


CREATE TABLE IF NOT EXISTS user_interests (
    user_id INT UNSIGNED NOT NULL,
    category VARCHAR(30) NOT NULL,
    PRIMARY KEY (user_id, category),
    CONSTRAINT fk_interest_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS email_outbox (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NULL,
    dedupe_key VARCHAR(80) NOT NULL UNIQUE,
    recipient VARCHAR(190) NOT NULL,
    subject VARCHAR(190) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('pending','sent','skipped') NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    INDEX idx_mail_pending (status, attempts),
    CONSTRAINT fk_mail_registration FOREIGN KEY (registration_id) REFERENCES event_registrations(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- Password reset codes (one-time passwords). Existing installations may also let
-- includes/password-reset.php create this table automatically on first use.
CREATE TABLE IF NOT EXISTS login_limits (
    user_id INT UNSIGNED PRIMARY KEY,
    attempts TINYINT UNSIGNED NOT NULL,
    window_start BIGINT NOT NULL,
    CONSTRAINT fk_login_limit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_reset_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_password_reset_user (user_id, created_at),
    CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Event cover images are stored in the database so they survive restarts.
CREATE TABLE IF NOT EXISTS event_images (
    id CHAR(32) NOT NULL PRIMARY KEY,
    mime VARCHAR(30) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Existing registrations receive their secure pass on first viewing.
SELECT 'Database upgrade complete' AS result;

SET @add_super_role = (SELECT COUNT(*) = 0 FROM information_schema.columns
    WHERE table_schema=DATABASE() AND table_name='users' AND column_name='is_super_admin');
SET @role_sql = IF(@add_super_role, 'ALTER TABLE users ADD COLUMN is_super_admin TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE role_stmt FROM @role_sql;
EXECUTE role_stmt;
DEALLOCATE PREPARE role_stmt;
UPDATE users SET is_super_admin=1 WHERE @add_super_role AND id=1 AND role='admin';

CREATE TABLE IF NOT EXISTS homepage_highlights (
    slot TINYINT UNSIGNED PRIMARY KEY,
    display_mode VARCHAR(12) NULL,
    label VARCHAR(24) NOT NULL,
    event_id INT UNSIGNED NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_homepage_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET @mode_sql = IF(EXISTS(SELECT 1 FROM information_schema.columns
    WHERE table_schema=DATABASE() AND table_name='homepage_highlights' AND column_name='display_mode'),
    'SELECT 1', 'ALTER TABLE homepage_highlights ADD COLUMN display_mode VARCHAR(12) NULL');
PREPARE mode_stmt FROM @mode_sql;
EXECUTE mode_stmt;
DEALLOCATE PREPARE mode_stmt;

CREATE TABLE IF NOT EXISTS user_bans (
    user_id INT UNSIGNED PRIMARY KEY,
    ban_start BIGINT NOT NULL,
    ban_end BIGINT NOT NULL,
    CONSTRAINT fk_ban_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_photos (
    user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    token CHAR(32) NOT NULL UNIQUE,
    mime VARCHAR(30) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    CONSTRAINT fk_photo_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

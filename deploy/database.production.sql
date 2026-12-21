-- Production schema for Event Management System.
-- Import this file into the empty `event_management` database.
-- It creates the schema and one administrator account, with no demo events.
-- The seed administrator uses the demo password from database.sql (ADMIN001 /
-- Admin@123). Change it immediately after first sign-in, or replace the password
-- hash below with your own bcrypt hash before importing. Never commit real
-- credentials.

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    roll_number VARCHAR(50) NOT NULL,
    college VARCHAR(190) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    phone VARCHAR(30) NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    is_super_admin TINYINT(1) NOT NULL DEFAULT 0,
    photo_path VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_roll_number (roll_number)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_bans (
    user_id INT UNSIGNED PRIMARY KEY,
    ban_start BIGINT NOT NULL,
    ban_end BIGINT NOT NULL,
    CONSTRAINT fk_ban_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_limits (
    user_id INT UNSIGNED PRIMARY KEY,
    attempts TINYINT UNSIGNED NOT NULL,
    window_start BIGINT NOT NULL,
    CONSTRAINT fk_login_limit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE password_reset_codes (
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

CREATE TABLE events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(160) NOT NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'Community',
    description TEXT NOT NULL,
    venue VARCHAR(180) NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    capacity INT UNSIGNED NOT NULL DEFAULT 50,
    image_path VARCHAR(255) NULL,
    status ENUM('draft', 'published', 'completed') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_events_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_events_status_date (status, starts_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS homepage_highlights (
    slot TINYINT UNSIGNED PRIMARY KEY,
    display_mode VARCHAR(12) NULL,
    label VARCHAR(24) NOT NULL,
    event_id INT UNSIGNED NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_homepage_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE event_registrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    attendee_name VARCHAR(100) NULL,
    pass_token CHAR(64) NULL,
    pass_code CHAR(12) NULL,
    checked_in_at DATETIME NULL,
    checked_in_by INT UNSIGNED NULL,
    interest_status ENUM('interested', 'registered', 'cancelled') NOT NULL DEFAULT 'interested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pass_token (pass_token),
    UNIQUE KEY uq_pass_code (pass_code),
    INDEX idx_registration_status (interest_status, event_id),
    INDEX idx_registration_user (user_id, interest_status),
    CONSTRAINT fk_checkin_admin FOREIGN KEY (checked_in_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_event_user (event_id, user_id),
    CONSTRAINT fk_reg_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_reg_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE feedback (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    event_id INT UNSIGNED NULL,
    rating TINYINT UNSIGNED NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_feedback_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
    CONSTRAINT chk_feedback_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

-- Event cover images live in the database so they survive container restarts.
CREATE TABLE event_images (
    id CHAR(32) NOT NULL PRIMARY KEY,
    mime VARCHAR(30) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE user_interests (
    user_id INT UNSIGNED NOT NULL,
    category VARCHAR(30) NOT NULL,
    PRIMARY KEY (user_id, category),
    CONSTRAINT fk_interest_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE email_outbox (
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

-- Initial administrator. Change the email, roll number and password after first sign-in.
INSERT INTO users (name, roll_number, college, email, phone, password, role) VALUES
('System Administrator', 'ADMIN001', 'Event Management System', 'admin@eventms.local', NULL, '$2y$12$xHC/FJDg1GaJKABIn9JzZeiASL06haxfjxw8cuQoeqQ8z27xumVLG', 'admin');

UPDATE users SET is_super_admin=1 WHERE id=1 AND role='admin';

CREATE TABLE IF NOT EXISTS user_photos (
    user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    token CHAR(32) NOT NULL UNIQUE,
    mime VARCHAR(30) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    CONSTRAINT fk_photo_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

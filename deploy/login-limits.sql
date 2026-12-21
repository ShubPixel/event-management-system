CREATE TABLE IF NOT EXISTS login_limits (
    user_id INT UNSIGNED PRIMARY KEY,
    attempts TINYINT UNSIGNED NOT NULL,
    window_start BIGINT NOT NULL,
    CONSTRAINT fk_login_limit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

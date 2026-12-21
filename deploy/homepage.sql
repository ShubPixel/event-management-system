CREATE TABLE IF NOT EXISTS homepage_highlights (
    slot TINYINT UNSIGNED PRIMARY KEY,
    display_mode VARCHAR(12) NULL,
    label VARCHAR(24) NOT NULL,
    event_id INT UNSIGNED NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_homepage_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL
) ENGINE=InnoDB;

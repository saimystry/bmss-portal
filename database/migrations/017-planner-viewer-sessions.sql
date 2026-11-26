CREATE TABLE IF NOT EXISTS campus_planner_viewer_grants (
    token_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    planner_id BIGINT UNSIGNED NOT NULL,
    credential_stamp CHAR(64) CHARACTER SET ascii NOT NULL,
    restore_epoch VARCHAR(255) NOT NULL,
    kind ENUM('launch', 'session') NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX idx_planner_viewer_expiry (expires_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (planner_id) REFERENCES campus_planners(id) ON DELETE CASCADE
) ENGINE=InnoDB;

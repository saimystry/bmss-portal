CREATE TABLE IF NOT EXISTS campus_planner_offerings (
    planner_id BIGINT UNSIGNED NOT NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (planner_id, offering_id),
    FOREIGN KEY (planner_id) REFERENCES campus_planners(id) ON DELETE CASCADE,
    FOREIGN KEY (offering_id) REFERENCES subject_offerings(id)
) ENGINE=InnoDB;

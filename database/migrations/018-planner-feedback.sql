CREATE TABLE campus_planner_feedback (
    planner_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    usefulness TINYINT UNSIGNED NOT NULL,
    clarity TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(2000) NOT NULL DEFAULT '',
    is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (planner_id, teacher_id),
    CONSTRAINT fk_planner_feedback_planner FOREIGN KEY (planner_id) REFERENCES campus_planners (id) ON DELETE CASCADE,
    CONSTRAINT fk_planner_feedback_teacher FOREIGN KEY (teacher_id) REFERENCES users (id),
    CONSTRAINT ck_planner_feedback_usefulness CHECK (usefulness BETWEEN 1 AND 5),
    CONSTRAINT ck_planner_feedback_clarity CHECK (clarity BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

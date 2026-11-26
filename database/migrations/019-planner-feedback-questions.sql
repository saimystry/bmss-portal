ALTER TABLE campus_planner_feedback ADD COLUMN alignment TINYINT UNSIGNED NULL CHECK (alignment BETWEEN 1 AND 5);
ALTER TABLE campus_planner_feedback ADD COLUMN timing TINYINT UNSIGNED NULL CHECK (timing BETWEEN 1 AND 5);
ALTER TABLE campus_planner_feedback ADD COLUMN materials TINYINT UNSIGNED NULL CHECK (materials BETWEEN 1 AND 5);

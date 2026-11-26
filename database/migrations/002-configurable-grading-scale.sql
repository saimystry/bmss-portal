USE bmjs_school;

CREATE TABLE IF NOT EXISTS numeric_grade_bands (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    grade_label VARCHAR(30) NOT NULL,
    minimum_percentage DECIMAL(5,2) UNSIGNED NOT NULL,
    is_passing TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_numeric_grade_label (grade_label),
    UNIQUE KEY uq_numeric_grade_minimum (minimum_percentage)
) ENGINE=InnoDB;

INSERT IGNORE INTO numeric_grade_bands (grade_label, minimum_percentage, is_passing) VALUES
    ('F', 0.00, 0),
    ('D', 50.00, 1),
    ('C', 60.00, 1),
    ('B', 70.00, 1),
    ('A', 80.00, 1),
    ('A*', 90.00, 1);

UPDATE student_result_rows rr
JOIN result_revisions r ON r.id = rr.revision_id
JOIN result_sets rs ON rs.id = r.result_set_id
JOIN subject_offerings so ON so.id = rs.offering_id
JOIN subjects sub ON sub.id = so.subject_id AND sub.grading_mode = 'marks'
LEFT JOIN assessment_components fa
    ON fa.assessment_id = rs.assessment_id AND fa.component = 'fa' AND fa.is_included = 1
LEFT JOIN assessment_components sa
    ON sa.assessment_id = rs.assessment_id AND sa.component = 'sa' AND sa.is_included = 1
SET rr.grade = (
    SELECT band.grade_label
    FROM numeric_grade_bands band
    WHERE band.minimum_percentage <=
        (COALESCE(rr.formative_marks, 0) + COALESCE(rr.summative_marks, 0))
        / NULLIF(COALESCE(fa.maximum_marks, 0) + COALESCE(sa.maximum_marks, 0), 0) * 100
    ORDER BY band.minimum_percentage DESC
    LIMIT 1
)
WHERE rr.grade IS NULL
  AND (rr.formative_marks IS NOT NULL OR rr.summative_marks IS NOT NULL)
  AND COALESCE(fa.maximum_marks, 0) + COALESCE(sa.maximum_marks, 0) > 0;

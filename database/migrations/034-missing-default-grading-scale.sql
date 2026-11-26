INSERT INTO numeric_grade_bands (grade_label, minimum_percentage, is_passing)
SELECT defaults.grade_label, defaults.minimum_percentage, defaults.is_passing
FROM (
    SELECT 'F' AS grade_label, 0.00 AS minimum_percentage, 0 AS is_passing
    UNION ALL SELECT 'D', 50.00, 1
    UNION ALL SELECT 'C', 60.00, 1
    UNION ALL SELECT 'B', 70.00, 1
    UNION ALL SELECT 'A', 80.00, 1
    UNION ALL SELECT 'A*', 90.00, 1
) AS defaults
WHERE NOT EXISTS (SELECT 1 FROM numeric_grade_bands);

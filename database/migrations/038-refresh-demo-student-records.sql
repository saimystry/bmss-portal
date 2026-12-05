USE bmss;

UPDATE student_family_profiles f
JOIN students s ON s.id = f.student_id
SET f.father_cnic = CASE
        WHEN s.admission_number = 'BES-26-0010' THEN NULL
        ELSE CONCAT('99999', LPAD(CAST(SUBSTRING_INDEX(s.admission_number, '-', -1) AS UNSIGNED), 7, '0'), '1')
    END,
    f.mother_cnic = CASE
        WHEN s.admission_number = 'BES-26-0010' THEN NULL
        ELSE CONCAT('99998', LPAD(CAST(SUBSTRING_INDEX(s.admission_number, '-', -1) AS UNSIGNED), 7, '0'), '2')
    END,
    f.emergency_cnic_1 = CONCAT('99997', LPAD(CAST(SUBSTRING_INDEX(s.admission_number, '-', -1) AS UNSIGNED), 7, '0'), '3'),
    f.guardian_cnic = CASE
        WHEN s.admission_number = 'BES-26-0010' THEN CONCAT('99996', LPAD(CAST(SUBSTRING_INDEX(s.admission_number, '-', -1) AS UNSIGNED), 7, '0'), '4')
        ELSE NULL
    END
WHERE s.admission_number BETWEEN 'BES-26-0001' AND 'BES-26-0010'
  AND s.full_name LIKE 'Demo %'
  AND s.notes = 'Fictional record for local testing.';

UPDATE students
SET father_status = 'deceased',
    mother_status = 'deceased',
    guardian_name = 'Demo Amina Ali',
    guardian_phone = '03400000010'
WHERE admission_number = 'BES-26-0010'
  AND full_name LIKE 'Demo %'
  AND notes = 'Fictional record for local testing.';

UPDATE student_family_profiles f
JOIN students s ON s.id = f.student_id
SET f.guardian_name = 'Demo Amina Ali',
    f.guardian_phone = '03400000010',
    f.guardian_relationship = 'Aunt',
    f.guardian_court_order = 'DEMO-COURT-0010'
WHERE s.admission_number = 'BES-26-0010'
  AND s.full_name LIKE 'Demo %'
  AND s.notes = 'Fictional record for local testing.';

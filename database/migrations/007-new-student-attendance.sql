USE bmjs_school;

ALTER TABLE student_result_rows
    MODIFY exam_attendance ENUM('present', 'absent', 'late', 'excused', 'other', 'new_student') NOT NULL DEFAULT 'present';

ALTER TABLE users MODIFY COLUMN role ENUM('teacher', 'admin', 'super_admin', 'principal', 'curriculum_team', 'accounts', 'hr', 'admission_officer') NOT NULL;
CREATE TABLE staff_profiles (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    father_or_husband_name VARCHAR(180) NULL,
    cnic CHAR(13) NULL,
    phone VARCHAR(40) NULL,
    qualifications TEXT NULL,
    professional_history TEXT NULL,
    photo_mime VARCHAR(20) NULL,
    photo_data MEDIUMBLOB NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_profiles_cnic (cnic),
    CONSTRAINT fk_staff_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO staff_profiles (user_id, phone) SELECT user_id, phone FROM teacher_profiles WHERE phone IS NOT NULL;
CREATE TABLE student_family_profiles (
    student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    father_name VARCHAR(180) NULL,
    father_phone VARCHAR(40) NULL,
    father_occupation VARCHAR(150) NULL,
    father_email VARCHAR(254) NULL,
    mother_name VARCHAR(180) NULL,
    mother_phone VARCHAR(40) NULL,
    mother_occupation VARCHAR(150) NULL,
    mother_email VARCHAR(254) NULL,
    emergency_name VARCHAR(180) NULL,
    emergency_relationship VARCHAR(80) NULL,
    emergency_phone VARCHAR(40) NULL,
    home_address VARCHAR(300) NULL,
    CONSTRAINT fk_student_family_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

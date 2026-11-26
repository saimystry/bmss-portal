CREATE TABLE student_photos (
    student_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    photo_data MEDIUMBLOB NOT NULL,
    CONSTRAINT fk_student_photos_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT ck_student_photo_size CHECK (OCTET_LENGTH(photo_data) BETWEEN 1 AND 200000)
) ENGINE=InnoDB;

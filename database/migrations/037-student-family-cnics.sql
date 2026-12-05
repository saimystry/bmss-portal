USE bmss;

ALTER TABLE student_family_profiles
    ADD COLUMN father_cnic VARCHAR(13) NULL AFTER father_name;

ALTER TABLE student_family_profiles
    ADD COLUMN mother_cnic VARCHAR(13) NULL AFTER mother_name;

ALTER TABLE student_family_profiles
    ADD COLUMN guardian_cnic VARCHAR(13) NULL AFTER guardian_name;

ALTER TABLE student_family_profiles
    ADD COLUMN emergency_cnic_1 VARCHAR(13) NULL AFTER emergency_name_1;

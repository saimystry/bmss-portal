USE bmss;

-- Add parent status fields to students table
ALTER TABLE students
    ADD COLUMN father_status ENUM('alive', 'deceased', 'absent', 'unknown') NOT NULL DEFAULT 'alive' AFTER guardian_phone,
    ADD COLUMN mother_status ENUM('alive', 'deceased', 'absent', 'unknown') NOT NULL DEFAULT 'alive' AFTER father_status;

-- Add legal guardian fields to student_family_profiles (only used when both parents unavailable)
ALTER TABLE student_family_profiles
    ADD COLUMN guardian_name VARCHAR(180) NULL AFTER home_address,
    ADD COLUMN guardian_phone VARCHAR(40) NULL AFTER guardian_name,
    ADD COLUMN guardian_relationship VARCHAR(80) NULL AFTER guardian_phone,
    ADD COLUMN guardian_court_order VARCHAR(255) NULL AFTER guardian_relationship;

-- Rename emergency fields to emergency_contact_1 and add emergency_contact_2
ALTER TABLE student_family_profiles
    CHANGE COLUMN emergency_name emergency_name_1 VARCHAR(180) NOT NULL,
    CHANGE COLUMN emergency_relationship emergency_relationship_1 VARCHAR(80) NOT NULL,
    CHANGE COLUMN emergency_phone emergency_phone_1 VARCHAR(40) NOT NULL,
    ADD COLUMN emergency_name_2 VARCHAR(180) NULL AFTER emergency_phone_1,
    ADD COLUMN emergency_relationship_2 VARCHAR(80) NULL AFTER emergency_name_2,
    ADD COLUMN emergency_phone_2 VARCHAR(40) NULL AFTER emergency_relationship_2;

-- Add check constraint: if both parents not alive, guardian info required
-- This will be enforced at application level for flexibility

-- Update existing records: set default statuses
UPDATE students SET father_status = 'alive', mother_status = 'alive' WHERE father_status IS NULL OR mother_status IS NULL;

-- For existing records, move old emergency data to emergency_contact_1
-- (already done by CHANGE COLUMN above)
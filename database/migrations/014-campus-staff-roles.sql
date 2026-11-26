ALTER TABLE users MODIFY COLUMN role ENUM('teacher', 'admin', 'super_admin', 'principal', 'curriculum_team', 'accounts', 'hr') NOT NULL;

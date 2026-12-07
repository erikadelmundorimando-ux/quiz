-- Normalize academic structure while preserving the existing `subjects` table
-- as the class-offering table used by the application.

CREATE TABLE IF NOT EXISTS sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    section_code VARCHAR(50) NOT NULL,
    program VARCHAR(100) NOT NULL,
    year_level VARCHAR(30) NOT NULL,
    school_year VARCHAR(20) NOT NULL,
    adviser_id INT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_college_section_term (program, year_level, section_code, school_year),
    CONSTRAINT fk_sections_adviser FOREIGN KEY (adviser_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subject_catalog (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_code VARCHAR(50) NOT NULL,
    subject_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subject_code (subject_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE users ADD COLUMN IF NOT EXISTS section_id INT NULL AFTER section;
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS catalog_subject_id INT NULL AFTER id;
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS section_id INT NULL AFTER teacher_id;

ALTER TABLE users ADD KEY idx_users_section_id (section_id);
ALTER TABLE users ADD CONSTRAINT fk_users_section FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE SET NULL;
ALTER TABLE subjects ADD KEY idx_subjects_catalog_id (catalog_subject_id);
ALTER TABLE subjects ADD KEY idx_subjects_section_id (section_id);
ALTER TABLE subjects ADD CONSTRAINT fk_subjects_catalog FOREIGN KEY (catalog_subject_id) REFERENCES subject_catalog(id);
ALTER TABLE subjects ADD CONSTRAINT fk_subjects_section FOREIGN KEY (section_id) REFERENCES sections(id);

INSERT IGNORE INTO sections (section_code, program, year_level, school_year)
SELECT DISTINCT TRIM(section), 'Unspecified Program', 'Unspecified Year', COALESCE(NULLIF((SELECT MAX(school_year) FROM subjects), ''), '2025-2026')
FROM users
WHERE role = 'student' AND section IS NOT NULL AND TRIM(section) <> '';

INSERT IGNORE INTO sections (section_code, program, year_level, school_year)
VALUES ('UNASSIGNED', 'Unspecified Program', 'Unspecified Year', COALESCE(NULLIF((SELECT MAX(school_year) FROM subjects), ''), '2025-2026'));

UPDATE users u
LEFT JOIN sections sec ON sec.section_code = u.section
SET u.section_id = COALESCE(sec.id, (SELECT id FROM sections WHERE section_code='UNASSIGNED' ORDER BY id DESC LIMIT 1))
WHERE u.role = 'student' AND u.section_id IS NULL;

UPDATE users u
JOIN sections sec ON sec.id = u.section_id
SET u.section = sec.section_code
WHERE u.role = 'student';

INSERT IGNORE INTO subject_catalog (subject_code, subject_name)
SELECT DISTINCT subject_code, subject_name FROM subjects;

UPDATE subjects s
JOIN subject_catalog c ON c.subject_code = s.subject_code
SET s.catalog_subject_id = c.id
WHERE s.catalog_subject_id IS NULL;

UPDATE subjects
SET section_id = (SELECT id FROM sections WHERE section_code='UNASSIGNED' ORDER BY id DESC LIMIT 1)
WHERE section_id IS NULL;

-- Enroll all students in the section assigned to each class offering.
INSERT IGNORE INTO enrollments (student_id, subject_id)
SELECT u.id, s.id
FROM subjects s
JOIN users u ON u.role='student' AND u.section_id=s.section_id
WHERE s.section_id IS NOT NULL;


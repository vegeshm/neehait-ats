-- =====================================================================
-- Neeha IT ATS  ·  Migration 021  ·  Sample resumes on requirements (v1.9.58)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- Adds the table `requirement_sample_resumes`: any number of sample resumes
-- (PDF, DOC or DOCX) uploaded with a client requirement at the bottom of the
-- Add / Edit Requirement form. The files themselves are kept in
-- uploads/sample-resumes (never served directly; ajax/sample-resume.php checks
-- that the user can see the requirement).
--
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS requirement_sample_resumes (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    requirement_id  INT UNSIGNED NOT NULL,
    stored_file     VARCHAR(120) NOT NULL,
    original_name   VARCHAR(200) NOT NULL,
    file_size       INT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by     INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rsr_requirement (requirement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Records this migration for setup.php (same table the installer uses)
INSERT IGNORE INTO schema_migrations (migration) VALUES ('021_requirement_sample_resumes');

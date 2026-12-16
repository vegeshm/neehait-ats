-- =====================================================================
-- Neeha IT ATS  ·  Migration 007  ·  Requirement Full Job Description + Preferred Skills (v1.6.6)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Safe on existing data: only ADDS two empty columns to `requirements` when they
-- are missing. Nothing is dropped, truncated or overwritten. Re-runnable.
-- MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

-- Preferred (nice-to-have) skills; the existing `skills` column holds the Mandatory Skills
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'preferred_skills');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN preferred_skills TEXT NULL AFTER skills', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Full Job Description / Client JD (long text, line breaks kept as typed)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'job_description');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN job_description LONGTEXT NULL AFTER preferred_skills', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('007_requirement_job_description');

-- =====================================================================
-- Neeha IT ATS  ·  Migration 016  ·  Rich text editor (v1.9.11)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 015 (v1.9.6) first.
--
-- 1. New formatted (HTML) fields, all empty for existing records:
--      requirements.responsibilities        Roles and Responsibilities
--      requirements.candidate_requirements  Candidate Requirements
--      requirements.client_instructions     Additional Client Instructions
--      candidates.profile_summary           Candidate Profile Summary (Candidate Tracker)
-- 2. Fields that now hold formatted text get room for it (TEXT 64 KB -> MEDIUMTEXT 16 MB):
--      requirements.skills, requirements.preferred_skills, requirements.notes, interviews.feedback
--    MODIFY keeps every value; requirements.job_description is already LONGTEXT.
-- 3. The four tables are made utf8mb4 (they already are on a normal install), so emoji, ₹, accents
--    and Asian scripts pasted from Word, ChatGPT or email are stored correctly.
--
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

-- ---- 1. New columns ----
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'responsibilities');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN responsibilities MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER job_description', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'candidate_requirements');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN candidate_requirements MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER responsibilities', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'client_instructions');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN client_instructions MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER candidate_requirements', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'profile_summary');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN profile_summary MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER skills', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---- 2. TEXT -> MEDIUMTEXT (only while the column is still TEXT) ----
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'skills' AND DATA_TYPE IN ('text', 'tinytext', 'varchar'));
SET @s := IF(@c = 1, 'ALTER TABLE requirements MODIFY skills MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'preferred_skills' AND DATA_TYPE IN ('text', 'tinytext', 'varchar'));
SET @s := IF(@c = 1, 'ALTER TABLE requirements MODIFY preferred_skills MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'notes' AND DATA_TYPE IN ('text', 'tinytext', 'varchar'));
SET @s := IF(@c = 1, 'ALTER TABLE requirements MODIFY notes MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'interviews' AND COLUMN_NAME = 'feedback' AND DATA_TYPE IN ('text', 'tinytext', 'varchar'));
SET @s := IF(@c = 1, 'ALTER TABLE interviews MODIFY feedback MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---- 3. utf8mb4 tables (only if a table is still on an older character set) ----
SET @c := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND TABLE_COLLATION NOT LIKE 'utf8mb4%');
SET @s := IF(@c = 1, 'ALTER TABLE requirements CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND TABLE_COLLATION NOT LIKE 'utf8mb4%');
SET @s := IF(@c = 1, 'ALTER TABLE candidates CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'interviews' AND TABLE_COLLATION NOT LIKE 'utf8mb4%');
SET @s := IF(@c = 1, 'ALTER TABLE interviews CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('016_rich_text_fields');

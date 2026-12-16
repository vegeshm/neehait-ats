-- =====================================================================
-- Neeha IT ATS  ·  Migration 018  ·  More candidate details from the resume (v1.9.15)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- New, optional Candidate Tracker fields (empty for existing records):
--   candidates.current_designation   Current Designation
--   candidates.linkedin_url          LinkedIn Profile URL
--   candidates.education             Educational Qualifications
--   candidates.previous_employment   Previous Employment Details
-- (The Candidate Database profile already has designation and education columns;
--  the tracker values are copied there when a candidate is saved.)
--
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'current_designation');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN current_designation VARCHAR(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER current_company', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'linkedin_url');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN linkedin_url VARCHAR(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER alternate_phone', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'education');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN education TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER skills', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'previous_employment');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN previous_employment TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER education', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('018_candidate_resume_fields');

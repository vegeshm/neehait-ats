-- =====================================================================
-- Neeha IT ATS  ·  Migration 012  ·  More candidate tracker fields (v1.9.2)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 011 (v1.9.1) first.
-- Safe on existing data: adds five empty columns to `candidates` when they are missing
-- (sourced_on, current_company, relevant_experience, dob, pan_number), then fills
-- sourced_on from the date each candidate was added, and Current Company / DOB from the
-- linked Candidate Database profile where they are still empty.
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'sourced_on');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN sourced_on DATE NULL AFTER cand_code', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'current_company');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN current_company VARCHAR(200) NULL AFTER alternate_phone', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'relevant_experience');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN relevant_experience VARCHAR(60) NULL AFTER experience', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'dob');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN dob DATE NULL AFTER expected_ctc', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'pan_number');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN pan_number CHAR(10) NULL AFTER dob', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Date: the day the candidate was added (only where empty)
UPDATE candidates SET sourced_on = DATE(created_at) WHERE sourced_on IS NULL;

-- Current Company and DOB: same values as the Candidate Database profile (only where empty)
UPDATE candidates c JOIN candidate_profiles p ON p.id = c.profile_id
SET c.current_company = p.company
WHERE (c.current_company IS NULL OR c.current_company = '') AND p.company IS NOT NULL AND p.company <> '';

UPDATE candidates c JOIN candidate_profiles p ON p.id = c.profile_id
SET c.dob = p.dob
WHERE c.dob IS NULL AND p.dob IS NOT NULL;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('012_candidate_tracker_fields');

-- =====================================================================
-- Neeha IT ATS  ·  Migration 015  ·  Client JD file on requirements (v1.9.6)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 014 (v1.9.4) first.
-- Adds three empty columns to `requirements`:
--   jd_source    'text' (JD typed or pasted, the default for every existing requirement) or 'file'
--   jd_file      random stored file name inside uploads/client-jd (never served directly)
--   jd_original  the file name that was uploaded
-- Nothing is dropped or overwritten; existing job descriptions stay as they are. Re-runnable.
-- MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'jd_source');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN jd_source VARCHAR(10) NOT NULL DEFAULT ''text'' AFTER job_description', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'jd_file');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN jd_file VARCHAR(120) NULL AFTER jd_source', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'jd_original');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN jd_original VARCHAR(200) NULL AFTER jd_file', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('015_requirement_jd_file');

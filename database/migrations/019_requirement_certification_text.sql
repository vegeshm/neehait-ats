-- =====================================================================
-- Neeha IT ATS  ·  Migration 019  ·  Mandatory Certification as formatted text (v1.9.25)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- requirements.certification VARCHAR(200) -> MEDIUMTEXT, so the Mandatory
-- Certification box on the Requirement form can hold formatted text (bullets,
-- bold, several lines) like Additional Client Instructions.
-- MODIFY keeps every saved value. Candidate certification is not changed.
--
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'certification' AND DATA_TYPE IN ('varchar', 'tinytext', 'text'));
SET @s := IF(@c = 1, 'ALTER TABLE requirements MODIFY certification MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Records this migration for setup.php (same table the installer uses)
INSERT IGNORE INTO schema_migrations (migration) VALUES ('019_requirement_certification_text');

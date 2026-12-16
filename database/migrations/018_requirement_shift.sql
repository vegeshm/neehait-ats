-- =====================================================================
-- Neeha IT ATS  ·  Migration 018  ·  Requirement Shift (v1.9.22)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- Adds requirements.shift: the working shift of the role (optional,
-- shown as "Shift" in Other Details on the Add / Edit Requirement form).
-- Values used by the app: Day Shift, Night Shift, Rotational Shift,
-- General Shift. Empty (NULL) = not specified.
--
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'shift');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN shift VARCHAR(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER work_mode', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Records this migration for setup.php (same table the installer uses)
INSERT IGNORE INTO schema_migrations (migration) VALUES ('018_requirement_shift');

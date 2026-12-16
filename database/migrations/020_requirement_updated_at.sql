-- =====================================================================
-- Neeha IT ATS  ·  Migration 020  ·  Requirement "Updated" date (v1.9.30)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- requirements.updated_at = when the requirement was last edited and saved
-- (Edit form, inline status, bulk status / recruiter change). Shown as the
-- "Updated" column on the Requirements list; the list is ordered by
-- COALESCE(updated_at, created_at) DESC, id DESC (latest activity first).
--
-- 1. If updated_at is missing it is ADDED (empty = never updated).
-- 2. If it exists (it does on every install since v1.0) it is changed to
--    DATETIME NULL with no automatic ON UPDATE, so only a real edit saved by
--    the app moves it (the app sets it to NOW() itself). Saved dates are kept.
-- 3. Requirements whose updated_at is the same as created_at (give or take
--    2 seconds: the code number is written just after the insert) were never
--    edited: their updated_at is cleared so the list shows "—" for them.
--    created_at is never touched.
--
-- Nothing is dropped. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'updated_at');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Existing column: NULL allowed, no default, no ON UPDATE CURRENT_TIMESTAMP (keeps every saved value)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'updated_at'
            AND (IS_NULLABLE = 'NO' OR COLUMN_DEFAULT IS NOT NULL AND UPPER(COLUMN_DEFAULT) <> 'NULL' OR UPPER(EXTRA) LIKE '%ON UPDATE%'));
SET @s := IF(@c = 1, 'ALTER TABLE requirements MODIFY updated_at DATETIME NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Never edited -> empty (shown as "—"). Only runs the first time (recorded in schema_migrations below).
SET @done := (SELECT COUNT(*) FROM schema_migrations WHERE migration = '020_requirement_updated_at');
SET @s := IF(@done = 0, 'UPDATE requirements SET updated_at = NULL WHERE updated_at IS NOT NULL AND updated_at <= created_at + INTERVAL 2 SECOND', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Records this migration for setup.php (same table the installer uses)
INSERT IGNORE INTO schema_migrations (migration) VALUES ('020_requirement_updated_at');

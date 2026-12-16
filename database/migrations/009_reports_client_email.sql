-- =====================================================================
-- Neeha IT ATS  ·  Migration 009  ·  Reports, pipeline board, client submission email (v1.8.0)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 008 (v1.7.0) first.
-- Safe on existing data: adds the "Reports" module and its default permissions (first run only),
-- and two empty columns to `submissions` when they are missing. Nothing is dropped,
-- truncated or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

-- Reports page (Roles & Permissions shows it like every other module)
INSERT IGNORE INTO app_modules (module_key, name, section, actions, description, sort_order) VALUES
('reports', 'Reports', 'Recruitment', 'view,export',
 'Submission funnel, recruiter and client performance, time to submit and time to fill. Users without "All recruiters\' records" see only their own numbers.', 45);

-- Default permissions, only on the first run:
--   every role that can view submissions may view Reports (their own numbers);
--   roles with the HR Director view (all recruiters' records) may also export them.
INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT rp.role_id, 'reports', 'view' FROM role_permissions rp
WHERE rp.module_key = 'submissions' AND rp.action = 'view'
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '009_reports_client_email');

INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT rp.role_id, 'reports', 'export' FROM role_permissions rp
WHERE rp.module_key = 'all_records' AND rp.action = 'view'
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '009_reports_client_email');

-- When the profile was last emailed to the client, and by whom
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'submissions' AND COLUMN_NAME = 'client_emailed_at');
SET @s := IF(@c = 0, 'ALTER TABLE submissions ADD COLUMN client_emailed_at DATETIME NULL', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'submissions' AND COLUMN_NAME = 'client_emailed_by');
SET @s := IF(@c = 0, 'ALTER TABLE submissions ADD COLUMN client_emailed_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('009_reports_client_email');

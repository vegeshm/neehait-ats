-- =====================================================================
-- Neeha IT ATS  ·  Migration 003  ·  Recruiter role + three sample users
-- Import in phpMyAdmin AFTER setup.php has created your administrator.
-- Re-runnable: existing usernames/emails are skipped, nothing is changed or deleted.
-- Users must choose a new password at first sign-in.
--   manager   / Manager@2026    (Manager role: all records)
--   staff     / Staff@2026      (Staff / Recruiter role: own records)
--   recruiter / Recruiter@2026  (Recruiter role: own records)
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('recruiter', 'Recruiter', 'Works on the requirements, candidates and submissions assigned to them', 0);

-- Recruiter starts with the same permissions as Staff (only on first run)
INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT rr.id, rp.module_key, rp.action FROM role_permissions rp
JOIN roles rs ON rs.id = rp.role_id AND rs.slug = 'staff'
JOIN roles rr ON rr.slug = 'recruiter'
WHERE NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '003_sample_users');

INSERT IGNORE INTO users (role_id, full_name, email, username, password_hash, status, must_change_password)
SELECT r.id, 'Maya Manager (sample)', 'manager@neehait.local', 'manager', '$2y$10$.snc0MzmKuBiHtypY3OJ1..d.jpuo1EmDbiWz86rLdzL2VEJ26tsy', 'active', 1
FROM roles r WHERE r.slug = 'manager'
  AND EXISTS (SELECT 1 FROM users a JOIN roles ar ON ar.id = a.role_id WHERE ar.slug = 'admin');

INSERT IGNORE INTO users (role_id, full_name, email, username, password_hash, status, must_change_password)
SELECT r.id, 'Sam Staff (sample)', 'staff@neehait.local', 'staff', '$2y$10$1h/DtQXWapU6BmMxO/gyDO/CM1gtFAYxNZy.j1xu0sfhsJZFMr.76', 'active', 1
FROM roles r WHERE r.slug = 'staff'
  AND EXISTS (SELECT 1 FROM users a JOIN roles ar ON ar.id = a.role_id WHERE ar.slug = 'admin');

INSERT IGNORE INTO users (role_id, full_name, email, username, password_hash, status, must_change_password)
SELECT r.id, 'Riya Recruiter (sample)', 'recruiter@neehait.local', 'recruiter', '$2y$10$24Im71ClT/nPa7uSvuG6yONQETPoTt4woUNFdBqrJ96OWQ/at7.k2', 'active', 1
FROM roles r WHERE r.slug = 'recruiter'
  AND EXISTS (SELECT 1 FROM users a JOIN roles ar ON ar.id = a.role_id WHERE ar.slug = 'admin');

-- Recorded only once the users exist, so running it before setup does nothing
INSERT IGNORE INTO schema_migrations (migration)
SELECT '003_sample_users' FROM DUAL
WHERE EXISTS (SELECT 1 FROM users a JOIN roles ar ON ar.id = a.role_id WHERE ar.slug = 'admin');

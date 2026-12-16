-- =====================================================================
-- Neeha IT ATS  ·  Migration 013  ·  New candidate notification email (v1.9.3)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 012 (v1.9.2) first.
-- Adds two settings only if they are missing:
--   new_candidate_emails   = 1   (Yes: email when a candidate is added through Add Candidate)
--   new_candidate_email_to = visitchaitanya2005@gmail.com
-- No tables or columns change. Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('new_candidate_emails', '1'),
  ('new_candidate_email_to', 'visitchaitanya2005@gmail.com');

INSERT IGNORE INTO schema_migrations (migration) VALUES ('013_new_candidate_email');

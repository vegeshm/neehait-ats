-- Neeha IT ATS  ·  LOCAL catch-up v1.6 -> v1.9.30: migrations 007-020 in one file. Safe to import again.
-- Import in phpMyAdmin on the local database neehait_ats. Needs migrations 001-006 (v1.6.0).

-- ===== 007_requirement_job_description.sql =====
-- =====================================================================
-- Neeha IT ATS  ·  Migration 007  ·  Requirement Full Job Description + Preferred Skills (v1.6.6)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Safe on existing data: only ADDS two empty columns to `requirements` when they
-- are missing. Nothing is dropped, truncated or overwritten. Re-runnable.
-- MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

-- Preferred (nice-to-have) skills; the existing `skills` column holds the Mandatory Skills
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'preferred_skills');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN preferred_skills TEXT NULL AFTER skills', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Full Job Description / Client JD (long text, line breaks kept as typed)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'job_description');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN job_description LONGTEXT NULL AFTER preferred_skills', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('007_requirement_job_description');

-- ===== 008_interviews_followups.sql =====
-- =====================================================================
-- Neeha IT ATS  ·  Migration 008  ·  Interviews, contact log, follow-ups (v1.7.0)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Safe on existing data: only CREATES two new tables, ADDS three empty columns
-- to `candidates` when they are missing, and adds four settings with INSERT IGNORE.
-- Nothing is dropped, truncated or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

-- Interviews: one row per interview round of a client submission
CREATE TABLE IF NOT EXISTS interviews (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  submission_id    INT UNSIGNED NOT NULL,
  round            VARCHAR(40)  NOT NULL DEFAULT 'L1',
  scheduled_at     DATETIME     NOT NULL,
  duration_min     SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  mode             VARCHAR(30)  NOT NULL DEFAULT 'Video call',
  location         VARCHAR(500) NULL,            -- meeting link, phone number or office address
  interviewer      VARCHAR(200) NULL,
  status           VARCHAR(20)  NOT NULL DEFAULT 'Scheduled',   -- Scheduled, Completed, Cancelled, No show
  result           VARCHAR(20)  NULL,            -- Selected, Next round, On hold, Rejected
  feedback         TEXT NULL,
  reminder_sent_at DATETIME NULL,
  created_by       INT UNSIGNED NULL,
  updated_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at       DATETIME NULL,
  KEY idx_int_submission (submission_id),
  KEY idx_int_when (status, scheduled_at),
  CONSTRAINT fk_int_submission FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
  CONSTRAINT fk_int_created    FOREIGN KEY (created_by)    REFERENCES users(id)       ON DELETE SET NULL,
  CONSTRAINT fk_int_updated    FOREIGN KEY (updated_by)    REFERENCES users(id)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contact log: every call / WhatsApp / email / note made to a candidate
CREATE TABLE IF NOT EXISTS contact_logs (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  candidate_id  INT UNSIGNED NOT NULL,
  channel       VARCHAR(20)  NOT NULL,           -- call, whatsapp, email, sms, meeting, other
  note          VARCHAR(500) NULL,
  user_id       INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cl_candidate (candidate_id, created_at),
  CONSTRAINT fk_cl_candidate FOREIGN KEY (candidate_id) REFERENCES candidates(id) ON DELETE CASCADE,
  CONSTRAINT fk_cl_user      FOREIGN KEY (user_id)      REFERENCES users(id)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Last contacted" on each candidate tracker row
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'last_contacted_at');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN last_contacted_at DATETIME NULL', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'last_contacted_by');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN last_contacted_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'last_contact_channel');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN last_contact_channel VARCHAR(20) NULL', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND INDEX_NAME = 'idx_cand_last_contact');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD KEY idx_cand_last_contact (last_contacted_at)', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Settings (INSERT IGNORE: values already saved in Settings are kept)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('followup_stale_days', '5'),        -- dashboard: candidates not contacted for this many days
  ('whatsapp_country_code', '91'),     -- added to 10-digit mobile numbers for WhatsApp / call links
  ('interview_emails', '1'),           -- email the recruiter when an interview is scheduled, changed or cancelled
  ('interview_reminder_hours', '24');  -- reminder email this many hours before the interview

INSERT IGNORE INTO schema_migrations (migration) VALUES ('008_interviews_followups');

-- ===== 009_reports_client_email.sql =====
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

-- ===== 010_resume_text_status_links_placements.sql =====
-- =====================================================================
-- Neeha IT ATS  ·  Migration 010  ·  Resume text search, client status links, placements (v1.9.0)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migrations 008 (v1.7.0) and 009 (v1.8.0) first.
-- Safe on existing data: only CREATES three new tables, adds the "Placements" module and its
-- default permissions (first run only) and two settings with INSERT IGNORE.
-- Nothing is dropped, truncated or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

-- Text read from each candidate's resume (PDF / DOCX / DOC), used by search
CREATE TABLE IF NOT EXISTS resume_texts (
  candidate_id  INT UNSIGNED NOT NULL PRIMARY KEY,
  content       MEDIUMTEXT   NULL,
  chars         INT UNSIGNED NOT NULL DEFAULT 0,
  method        VARCHAR(20)  NOT NULL DEFAULT '',
  parsed_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rt_candidate FOREIGN KEY (candidate_id) REFERENCES candidates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Read-only status links for clients (no login; candidate contact details are never shown)
CREATE TABLE IF NOT EXISTS client_links (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token           CHAR(40)     NOT NULL,
  client_id       INT UNSIGNED NOT NULL,
  requirement_id  INT UNSIGNED NULL,
  label           VARCHAR(150) NULL,
  show_names      VARCHAR(10)  NOT NULL DEFAULT 'full',
  hide_rejected   TINYINT(1)   NOT NULL DEFAULT 0,
  expires_at      DATETIME     NULL,
  revoked_at      DATETIME     NULL,
  revoked_by      INT UNSIGNED NULL,
  view_count      INT UNSIGNED NOT NULL DEFAULT 0,
  last_viewed_at  DATETIME     NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cl_token (token),
  KEY idx_cl_client (client_id),
  CONSTRAINT fk_cl_client FOREIGN KEY (client_id) REFERENCES clients (id),
  CONSTRAINT fk_cl_requirement FOREIGN KEY (requirement_id) REFERENCES requirements (id) ON DELETE SET NULL,
  CONSTRAINT fk_cl_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Placements: one per joined submission (start date, bill rate, pay rate -> margin)
CREATE TABLE IF NOT EXISTS placements (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plc_code        VARCHAR(30)  NOT NULL,
  submission_id   INT UNSIGNED NOT NULL,
  recruiter_id    INT UNSIGNED NULL,
  start_date      DATE         NOT NULL,
  end_date        DATE         NULL,
  status          VARCHAR(30)  NOT NULL DEFAULT 'Active',
  rate_type       VARCHAR(30)  NOT NULL DEFAULT 'Monthly',
  currency        VARCHAR(3)   NOT NULL DEFAULT 'INR',
  bill_rate       DECIMAL(14,2) NOT NULL DEFAULT 0,
  pay_rate        DECIMAL(14,2) NULL,
  notes           TEXT         NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at      DATETIME     NULL,
  UNIQUE KEY uq_plc_code (plc_code),
  KEY idx_plc_submission (submission_id),
  KEY idx_plc_recruiter (recruiter_id),
  KEY idx_plc_start (start_date),
  CONSTRAINT fk_plc_submission FOREIGN KEY (submission_id) REFERENCES submissions (id),
  CONSTRAINT fk_plc_recruiter FOREIGN KEY (recruiter_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_plc_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Placements page (Roles & Permissions shows it like every other module)
INSERT IGNORE INTO app_modules (module_key, name, section, actions, description, sort_order) VALUES
('placements', 'Placements', 'Recruitment', 'view,add,edit,delete,export',
 'Joined candidates: start date, bill rate, pay rate and margin. Rates are commercial data: by default only HR Director / Admin roles have access. Users without "All recruiters\' records" see only their own placements.', 42);

-- Default permissions, only on the first run: roles with the HR Director view (all recruiters' records) get every Placements action
INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT rp.role_id, 'placements', a.action FROM role_permissions rp
JOIN (SELECT 'view' AS action UNION SELECT 'add' UNION SELECT 'edit' UNION SELECT 'delete' UNION SELECT 'export') a
WHERE rp.module_key = 'all_records' AND rp.action = 'view'
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '010_resume_text_status_links_placements');

-- Monthly equivalents used for revenue and margin totals (Settings > Placements)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('hours_per_month', '176'), ('days_per_month', '22');

INSERT IGNORE INTO schema_migrations (migration) VALUES ('010_resume_text_status_links_placements');

-- ===== 011_candidate_preferred_location.sql =====
-- =====================================================================
-- Neeha IT ATS  ·  Migration 011  ·  Preferred Location on candidates (v1.9.1)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 010 (v1.9.0) first.
-- Safe on existing data: adds one empty column `preferred_locations` to `candidates` when it is
-- missing, then copies Preferred Locations from the linked Candidate Database profile into rows
-- where it is still empty. Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'preferred_locations');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN preferred_locations VARCHAR(500) NULL AFTER alternate_phone', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Same value as the person's Candidate Database profile (only where the tracker row has none yet)
UPDATE candidates c JOIN candidate_profiles p ON p.id = c.profile_id
SET c.preferred_locations = p.preferred_locations
WHERE (c.preferred_locations IS NULL OR c.preferred_locations = '')
  AND p.preferred_locations IS NOT NULL AND p.preferred_locations <> '';

INSERT IGNORE INTO schema_migrations (migration) VALUES ('011_candidate_preferred_location');

-- ===== 012_candidate_tracker_fields.sql =====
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

-- ===== 013_new_candidate_email.sql =====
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

-- ===== 014_client_contacts.sql =====
-- =====================================================================
-- Neeha IT ATS  ·  Migration 014  ·  Several phone numbers and email addresses per client (v1.9.4)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Needs migration 013 (v1.9.3) first.
-- Creates the table client_contacts (one row per phone number or email address of a client, one of
-- each kind marked primary) and copies every client's existing Email and Phone into it as the primary.
-- The Email and Phone columns of `clients` are kept and always hold the primary values, so every
-- existing screen, report and email keeps working. Nothing is dropped or overwritten. Re-runnable.
-- MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS client_contacts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  client_id   INT UNSIGNED NOT NULL,
  kind        ENUM('phone','email') NOT NULL,
  value       VARCHAR(190) NOT NULL,                 -- as typed (trimmed)
  value_key   VARCHAR(190) NOT NULL,                 -- lower-case email / digits of the phone: duplicate check
  is_primary  TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_client_contact (client_id, kind, value_key),
  KEY idx_client_contact_kind (client_id, kind, is_primary),
  KEY idx_client_contact_value (kind, value_key),
  CONSTRAINT fk_client_contact_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
  CONSTRAINT fk_client_contact_user   FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing email address of each client -> primary email (only for clients that have no emails in the new table yet)
INSERT IGNORE INTO client_contacts (client_id, kind, value, value_key, is_primary, sort_order, created_by)
SELECT cl.id, 'email', TRIM(cl.email), LOWER(TRIM(cl.email)), 1, 0, cl.created_by
FROM clients cl
WHERE cl.email IS NOT NULL AND TRIM(cl.email) <> ''
  AND NOT EXISTS (SELECT 1 FROM client_contacts x WHERE x.client_id = cl.id AND x.kind = 'email');

-- Existing phone number of each client -> primary phone (duplicate key = the digits of the number)
INSERT IGNORE INTO client_contacts (client_id, kind, value, value_key, is_primary, sort_order, created_by)
SELECT cl.id, 'phone', TRIM(cl.phone),
       REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(cl.phone), ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '+', ''), '/', ''),
       1, 0, cl.created_by
FROM clients cl
WHERE cl.phone IS NOT NULL AND TRIM(cl.phone) <> ''
  AND NOT EXISTS (SELECT 1 FROM client_contacts x WHERE x.client_id = cl.id AND x.kind = 'phone');

INSERT IGNORE INTO schema_migrations (migration) VALUES ('014_client_contacts');

-- ===== 015_requirement_jd_file.sql =====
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

-- ===== 016_rich_text_fields.sql =====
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

-- ===== 017_client_requirement_id.sql =====
-- =====================================================================
-- Neeha IT ATS  ·  Migration 017  ·  Client Requirement ID (v1.9.13)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- Adds requirements.client_req_id: the client's own requirement / job ID
-- (optional free text, shown as "Requirement ID" on the Add / Edit form,
-- before Direct Client / Submit To). The NEEHA-REQ-#### code is unchanged.
--
-- Nothing is dropped or overwritten. Re-runnable. MySQL 5.7+ / MariaDB 10.x.
-- =====================================================================
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'client_req_id');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN client_req_id VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER req_code', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND INDEX_NAME = 'idx_req_client_req_id');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD INDEX idx_req_client_req_id (client_req_id)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Records this migration for setup.php (same table the installer uses)
INSERT IGNORE INTO schema_migrations (migration) VALUES ('017_client_requirement_id');

-- ===== 018_requirement_shift.sql =====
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

-- ===== 019_requirement_certification_text.sql =====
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

-- ===== 020_requirement_updated_at.sql =====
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

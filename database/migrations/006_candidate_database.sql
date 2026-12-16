-- =====================================================================
-- Neeha IT ATS  ·  Migration 006  ·  Candidate Database (v1.6.0)
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
--
-- Adds the shared Candidate Database:
--   * candidate_profiles: one record per person (Excel import + Add Candidate)
--   * candidates.profile_id: each Candidate Tracker row (= one person on one
--     requirement) points to its database profile, so one person can be linked
--     to several requirements and keep the history of every opening.
--   * candidates.alternate_phone: second number, used for duplicate checks.
--   * New permission module "candidate_database".
--   * Every existing candidate gets a database profile (copied, not moved).
--
-- Safe on existing data: only ADDS a table, columns and permissions.
-- Nothing is dropped, truncated or overwritten. Re-runnable.
-- Works on MariaDB (XAMPP), MySQL 5.7 and MySQL 8.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS candidate_profiles (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  profile_code          VARCHAR(30)  NOT NULL,
  full_name             VARCHAR(150) NOT NULL,
  email                 VARCHAR(190) NULL,
  phone                 VARCHAR(40)  NULL,
  alternate_phone       VARCHAR(40)  NULL,
  email_key             VARCHAR(190) NULL,          -- lower-case email, for duplicate checks
  phone_key             VARCHAR(20)  NULL,          -- last 10 digits of the mobile number
  alt_phone_key         VARCHAR(20)  NULL,          -- last 10 digits of the secondary number
  designation           VARCHAR(200) NULL,
  company               VARCHAR(200) NULL,
  experience            VARCHAR(60)  NULL,          -- as typed / imported ("6", "6 Years 3 Months")
  experience_years      DECIMAL(4,1) NULL,          -- parsed number, for the minimum-experience filter
  current_location      VARCHAR(150) NULL,
  preferred_locations   VARCHAR(500) NULL,
  skills                TEXT NULL,
  job_role              VARCHAR(200) NULL,
  functional_area       VARCHAR(200) NULL,
  industry              VARCHAR(200) NULL,
  previous_designation  VARCHAR(200) NULL,
  notice_period         VARCHAR(100) NULL,
  certification         VARCHAR(200) NULL,
  education             TEXT NULL,
  profile_title         TEXT NULL,                  -- the long imported headline ("Original profile title")
  notes                 TEXT NULL,
  salary_lakhs          VARCHAR(40)  NULL,          -- HR Director only
  dob                   DATE NULL,                  -- HR Director only
  gender                VARCHAR(20)  NULL,          -- HR Director only
  source                VARCHAR(20)  NOT NULL DEFAULT 'manual',   -- manual, excel, tracker, migrated
  import_batch          VARCHAR(40)  NULL,
  source_candidate_id   INT UNSIGNED NULL,          -- set only for profiles created by this migration
  created_by            INT UNSIGNED NULL,
  updated_by            INT UNSIGNED NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at            DATETIME NULL,
  UNIQUE KEY uq_cp_code (profile_code),
  UNIQUE KEY uq_cp_source_candidate (source_candidate_id),
  KEY idx_cp_email (email_key),
  KEY idx_cp_phone (phone_key),
  KEY idx_cp_alt_phone (alt_phone_key),
  KEY idx_cp_experience (experience_years),
  KEY idx_cp_name (full_name),
  CONSTRAINT fk_cp_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_cp_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- candidates.alternate_phone ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'alternate_phone');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN alternate_phone VARCHAR(40) NULL AFTER phone', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- ---------- candidates.profile_id ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'profile_id');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD COLUMN profile_id INT UNSIGNED NULL AFTER cand_code', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND INDEX_NAME = 'idx_cand_profile');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD KEY idx_cand_profile (profile_id, requirement_id)', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND CONSTRAINT_NAME = 'fk_cand_profile');
SET @s := IF(@c = 0, 'ALTER TABLE candidates ADD CONSTRAINT fk_cand_profile FOREIGN KEY (profile_id) REFERENCES candidate_profiles(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- ---------- existing candidates -> database profiles ----------
-- One profile per existing candidate that has none yet (candidate emails were already unique).
INSERT IGNORE INTO candidate_profiles
  (profile_code, full_name, email, phone, email_key, phone_key, experience, current_location, skills,
   notice_period, certification, notes, source, source_candidate_id, created_by, created_at)
SELECT CONCAT('TMP-', c.id), c.full_name, NULLIF(TRIM(c.email), ''), NULLIF(TRIM(c.phone), ''),
       NULLIF(LOWER(TRIM(c.email)), ''),
       NULLIF(RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(c.phone, ''), ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', ''), 10), ''),
       c.experience, c.current_location, c.skills, c.notice_period, c.certification, NULL,
       'migrated', c.id, c.created_by, c.created_at
FROM candidates c
WHERE c.profile_id IS NULL AND c.deleted_at IS NULL;

UPDATE candidate_profiles SET profile_code = CONCAT('CDB-', LPAD(id, 5, '0')) WHERE profile_code LIKE 'TMP-%';

UPDATE candidates c JOIN candidate_profiles p ON p.source_candidate_id = c.id
   SET c.profile_id = p.id, c.updated_at = c.updated_at   -- keep "Last updated" as it was
 WHERE c.profile_id IS NULL;

-- (The app fills experience_years and tidies phone keys for these profiles the first time
--  the Candidate Database page is opened, so this file also works on MySQL 5.7.)

-- ---------- permissions ----------
INSERT IGNORE INTO app_modules (module_key, name, section, actions, description, sort_order) VALUES
('candidate_database', 'Candidate Database', 'Recruitment', 'view,add,edit,import',
 'Shared candidate profiles. Import = bulk Excel import (HR Director accounts only). Salary, date of birth and gender are shown to HR Director accounts only.', 35);

-- Default role permissions, only on the first run:
--   every role that can view / add / edit candidates gets the same on the Candidate Database;
--   roles with the HR Director view (all recruiters' records) also get Import.
INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT rp.role_id, 'candidate_database', rp.action FROM role_permissions rp
WHERE rp.module_key = 'candidates' AND rp.action IN ('view', 'add', 'edit')
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '006_candidate_database');

INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT rp.role_id, 'candidate_database', 'import' FROM role_permissions rp
WHERE rp.module_key = 'all_records' AND rp.action = 'view'
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '006_candidate_database');

INSERT IGNORE INTO schema_migrations (migration) VALUES ('006_candidate_database');

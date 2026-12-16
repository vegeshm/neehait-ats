-- =====================================================================
-- Neeha IT ATS  ·  Migration 004  ·  Requirement End Client / Payroll Company
--                                     (free text), Employment Type, email log
-- Import in phpMyAdmin: select database neehait_ats -> Import -> this file.
-- Safe on existing data: only ADDS columns, a table and settings.
-- Nothing is dropped, truncated or overwritten. Re-runnable (works on
-- MariaDB/XAMPP and MySQL 8).
--
-- Assigned Recruiter: the existing column requirements.recruiter_id
-- (FK -> users.id) is reused as the "assigned_recruiter_id".
-- The old end_client_id / payroll_client_id columns are kept; the app links
-- them automatically when the typed name matches a Client Directory entry.
-- =====================================================================
SET NAMES utf8mb4;

-- ---------- requirements.end_client ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'end_client');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN end_client VARCHAR(150) NULL AFTER end_client_id', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- ---------- requirements.payroll_company ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'payroll_company');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN payroll_company VARCHAR(150) NULL AFTER payroll_client_id', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- ---------- requirements.employment_type ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'employment_type');
SET @s := IF(@c = 0, 'ALTER TABLE requirements ADD COLUMN employment_type VARCHAR(60) NULL AFTER work_mode', 'SELECT 1');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- ---------- copy existing End Client / Payroll names into the new text columns ----------
-- Only fills the new columns where they are still empty; existing values are never changed.
UPDATE requirements r JOIN clients c ON c.id = r.end_client_id
   SET r.end_client = c.name, r.updated_at = r.updated_at   -- keep "Last updated" as it was
 WHERE (r.end_client IS NULL OR r.end_client = '');
UPDATE requirements r JOIN clients c ON c.id = r.payroll_client_id
   SET r.payroll_company = c.name, r.updated_at = r.updated_at
 WHERE (r.payroll_company IS NULL OR r.payroll_company = '');

-- ---------- email log ----------
CREATE TABLE IF NOT EXISTS email_logs (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  module             VARCHAR(40)  NOT NULL,                 -- requirements, auth, system
  record_id          INT UNSIGNED NULL,                     -- e.g. requirements.id
  event              VARCHAR(40)  NOT NULL,                 -- new, updated, reassigned, password_reset, test
  recipient_user_id  INT UNSIGNED NULL,
  recipient_name     VARCHAR(150) NULL,
  recipient_email    VARCHAR(190) NULL,
  subject            VARCHAR(255) NOT NULL DEFAULT '',
  mail_mode          VARCHAR(10)  NOT NULL DEFAULT 'log',   -- smtp, mail, log
  status             ENUM('sent','logged','failed','skipped') NOT NULL,
  error_message      VARCHAR(500) NULL,                     -- shown to administrators only
  content_hash       CHAR(64)     NULL,                     -- duplicate guard
  triggered_by       INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_record (module, record_id),
  KEY idx_email_hash (content_hash, created_at),
  KEY idx_email_status (status),
  CONSTRAINT fk_email_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_email_trigger   FOREIGN KEY (triggered_by)      REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- settings (INSERT IGNORE keeps any value you already saved) ----------
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('requirement_emails', '1');

INSERT IGNORE INTO schema_migrations (migration) VALUES ('004_requirement_recruiter_emails');

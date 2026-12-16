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

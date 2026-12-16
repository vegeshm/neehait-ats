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

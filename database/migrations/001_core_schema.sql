-- =====================================================================
-- Neeha IT ATS  ·  Migration 001  ·  Core schema
-- Safe to run more than once. Only CREATE TABLE IF NOT EXISTS is used:
-- no table is dropped, altered or emptied, so existing data is kept.
-- Compatible with MariaDB 10.4+ (XAMPP) and MySQL 8.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS schema_migrations (
  migration   VARCHAR(100) NOT NULL PRIMARY KEY,
  applied_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Access control ----------
CREATE TABLE IF NOT EXISTS roles (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug         VARCHAR(50)  NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  VARCHAR(255) NULL,
  is_system    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_roles_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  role_id               INT UNSIGNED NOT NULL,
  full_name             VARCHAR(150) NOT NULL,
  email                 VARCHAR(190) NOT NULL,
  username              VARCHAR(60)  NOT NULL,
  password_hash         VARCHAR(255) NOT NULL,
  phone                 VARCHAR(40)  NULL,
  status                ENUM('active','inactive') NOT NULL DEFAULT 'active',
  must_change_password  TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at         DATETIME NULL,
  last_login_ip         VARCHAR(45) NULL,
  created_by            INT UNSIGNED NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username),
  KEY idx_users_role (role_id),
  KEY idx_users_status (status),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_users_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every page/module that can be permissioned, and which actions apply to it.
CREATE TABLE IF NOT EXISTS app_modules (
  module_key   VARCHAR(50)  NOT NULL PRIMARY KEY,
  name         VARCHAR(100) NOT NULL,
  section      VARCHAR(50)  NOT NULL DEFAULT 'Recruitment',
  actions      VARCHAR(120) NOT NULL,           -- comma separated: view,add,edit,delete,export,import,approve
  description  VARCHAR(255) NULL,
  sort_order   INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id     INT UNSIGNED NOT NULL,
  module_key  VARCHAR(50)  NOT NULL,
  action      VARCHAR(20)  NOT NULL,
  PRIMARY KEY (role_id, module_key, action),
  CONSTRAINT fk_rp_role   FOREIGN KEY (role_id)    REFERENCES roles(id)              ON DELETE CASCADE,
  CONSTRAINT fk_rp_module FOREIGN KEY (module_key) REFERENCES app_modules(module_key) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-user overrides of the role defaults: allowed=1 grants, allowed=0 denies.
CREATE TABLE IF NOT EXISTS user_permissions (
  user_id     INT UNSIGNED NOT NULL,
  module_key  VARCHAR(50)  NOT NULL,
  action      VARCHAR(20)  NOT NULL,
  allowed     TINYINT(1)   NOT NULL,
  PRIMARY KEY (user_id, module_key, action),
  CONSTRAINT fk_up_user   FOREIGN KEY (user_id)    REFERENCES users(id)              ON DELETE CASCADE,
  CONSTRAINT fk_up_module FOREIGN KEY (module_key) REFERENCES app_modules(module_key) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Authentication ----------
CREATE TABLE IF NOT EXISTS login_history (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  login_name  VARCHAR(190) NOT NULL,
  ip          VARCHAR(45)  NOT NULL,
  user_agent  VARCHAR(255) NULL,
  success     TINYINT(1)   NOT NULL,
  reason      VARCHAR(100) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lh_user (user_id, created_at),
  KEY idx_lh_name (login_name, created_at),
  KEY idx_lh_ip (ip, created_at),
  CONSTRAINT fk_lh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remember-me tokens (selector + hashed validator; the validator is never stored in clear).
CREATE TABLE IF NOT EXISTS auth_tokens (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  selector        CHAR(24) NOT NULL,
  validator_hash  CHAR(64) NOT NULL,
  user_agent      VARCHAR(255) NULL,
  expires_at      DATETIME NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_at_selector (selector),
  KEY idx_at_user (user_id),
  CONSTRAINT fk_at_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Password reset tokens: stored as SHA-256 hash, expiring and single-use.
CREATE TABLE IF NOT EXISTS password_resets (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_ip  VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pr_token (token_hash),
  KEY idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Audit & settings ----------
CREATE TABLE IF NOT EXISTS activity_logs (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,
  module       VARCHAR(50)  NOT NULL,
  action       VARCHAR(30)  NOT NULL,
  record_id    VARCHAR(50)  NULL,
  description  VARCHAR(500) NOT NULL,
  ip           VARCHAR(45)  NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_al_user (user_id, created_at),
  KEY idx_al_module (module, created_at),
  KEY idx_al_created (created_at),
  CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key    VARCHAR(80) NOT NULL PRIMARY KEY,
  setting_value  TEXT NULL,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- ATS modules (from the HTML dashboard) ----------
CREATE TABLE IF NOT EXISTS clients (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name            VARCHAR(150) NOT NULL,
  type            VARCHAR(40)  NOT NULL DEFAULT 'Direct Client',
  contact_person  VARCHAR(150) NULL,
  email           VARCHAR(190) NULL,
  phone           VARCHAR(40)  NULL,
  location        VARCHAR(150) NULL,
  notes           TEXT NULL,
  status          VARCHAR(20)  NOT NULL DEFAULT 'Active',
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at      DATETIME NULL,
  UNIQUE KEY uq_clients_name (name),
  KEY idx_clients_type (type),
  CONSTRAINT fk_clients_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requirements (
  id                        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  req_code                  VARCHAR(30)  NOT NULL,
  title                     VARCHAR(200) NOT NULL,
  client_id                 INT UNSIGNED NOT NULL,          -- Direct client / Submit to
  end_client_id             INT UNSIGNED NULL,
  payroll_client_id         INT UNSIGNED NULL,
  industry                  VARCHAR(150) NULL,
  experience                VARCHAR(200) NULL,
  location                  VARCHAR(150) NULL,
  work_mode                 VARCHAR(60)  NULL,
  budget                    VARCHAR(200) NULL,
  joining                   VARCHAR(100) NULL,
  interview_process         VARCHAR(200) NULL,
  certification             VARCHAR(200) NULL,
  skills                    TEXT NULL,
  openings                  VARCHAR(50)  NULL,
  status                    VARCHAR(30)  NOT NULL DEFAULT 'Active',
  recruiter_id              INT UNSIGNED NULL,
  direct_submit_authorized  TINYINT(1) NOT NULL DEFAULT 0,  -- may profiles go straight to the end client?
  notes                     TEXT NULL,
  created_by                INT UNSIGNED NULL,
  created_at                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at                DATETIME NULL,
  UNIQUE KEY uq_req_code (req_code),
  KEY idx_req_status (status),
  KEY idx_req_recruiter (recruiter_id),
  KEY idx_req_client (client_id),
  CONSTRAINT fk_req_client    FOREIGN KEY (client_id)         REFERENCES clients(id) ON DELETE RESTRICT,
  CONSTRAINT fk_req_endclient FOREIGN KEY (end_client_id)     REFERENCES clients(id) ON DELETE SET NULL,
  CONSTRAINT fk_req_payroll   FOREIGN KEY (payroll_client_id) REFERENCES clients(id) ON DELETE SET NULL,
  CONSTRAINT fk_req_recruiter FOREIGN KEY (recruiter_id)      REFERENCES users(id)   ON DELETE SET NULL,
  CONSTRAINT fk_req_creator   FOREIGN KEY (created_by)        REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidates (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cand_code         VARCHAR(30)  NOT NULL,
  full_name         VARCHAR(150) NOT NULL,
  email             VARCHAR(190) NULL,
  phone             VARCHAR(40)  NULL,
  current_location  VARCHAR(150) NULL,
  requirement_id    INT UNSIGNED NULL,
  experience        VARCHAR(150) NULL,
  skills            TEXT NULL,
  certification     VARCHAR(200) NULL,
  notice_period     VARCHAR(100) NULL,
  current_ctc       VARCHAR(60)  NULL,
  expected_ctc      VARCHAR(60)  NULL,
  status            VARCHAR(30)  NOT NULL DEFAULT 'New',
  resume_file       VARCHAR(120) NULL,   -- random stored file name inside uploads/resumes
  resume_original   VARCHAR(200) NULL,   -- the file name the user uploaded
  recruiter_id      INT UNSIGNED NULL,
  notes             TEXT NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at        DATETIME NULL,
  UNIQUE KEY uq_cand_code (cand_code),
  KEY idx_cand_recruiter (recruiter_id),
  KEY idx_cand_requirement (requirement_id),
  KEY idx_cand_status (status),
  KEY idx_cand_email (email),
  CONSTRAINT fk_cand_requirement FOREIGN KEY (requirement_id) REFERENCES requirements(id) ON DELETE SET NULL,
  CONSTRAINT fk_cand_recruiter   FOREIGN KEY (recruiter_id)   REFERENCES users(id)        ON DELETE SET NULL,
  CONSTRAINT fk_cand_creator     FOREIGN KEY (created_by)     REFERENCES users(id)        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submissions (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sub_code                VARCHAR(30) NOT NULL,
  candidate_id            INT UNSIGNED NOT NULL,
  requirement_id          INT UNSIGNED NOT NULL,
  submitted_to_client_id  INT UNSIGNED NOT NULL,
  end_client_id           INT UNSIGNED NULL,
  status                  VARCHAR(30) NOT NULL DEFAULT 'Submitted',
  followup_date           DATE NULL,
  recruiter_id            INT UNSIGNED NULL,
  notes                   TEXT NULL,
  submitted_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by              INT UNSIGNED NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at              DATETIME NULL,
  UNIQUE KEY uq_sub_code (sub_code),
  KEY idx_sub_status (status),
  KEY idx_sub_recruiter (recruiter_id),
  KEY idx_sub_candidate (candidate_id),
  KEY idx_sub_requirement (requirement_id),
  KEY idx_sub_followup (followup_date),
  CONSTRAINT fk_sub_candidate   FOREIGN KEY (candidate_id)           REFERENCES candidates(id)   ON DELETE RESTRICT,
  CONSTRAINT fk_sub_requirement FOREIGN KEY (requirement_id)         REFERENCES requirements(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sub_client      FOREIGN KEY (submitted_to_client_id) REFERENCES clients(id)      ON DELETE RESTRICT,
  CONSTRAINT fk_sub_endclient   FOREIGN KEY (end_client_id)          REFERENCES clients(id)      ON DELETE SET NULL,
  CONSTRAINT fk_sub_recruiter   FOREIGN KEY (recruiter_id)           REFERENCES users(id)        ON DELETE SET NULL,
  CONSTRAINT fk_sub_creator     FOREIGN KEY (created_by)             REFERENCES users(id)        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every status change of a submission (candidate history).
CREATE TABLE IF NOT EXISTS submission_history (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  submission_id  INT UNSIGNED NOT NULL,
  old_status     VARCHAR(30) NULL,
  new_status     VARCHAR(30) NOT NULL,
  note           VARCHAR(500) NULL,
  user_id        INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sh_sub (submission_id, created_at),
  CONSTRAINT fk_sh_sub  FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
  CONSTRAINT fk_sh_user FOREIGN KEY (user_id)       REFERENCES users(id)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('001_core_schema');

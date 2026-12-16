-- =====================================================================
-- Neeha IT ATS  ·  Migration 005  ·  Several Assigned Recruiters per requirement
-- Import in phpMyAdmin: select the ATS database -> Import -> this file -> Go.
-- Safe on existing data: adds one table and copies each requirement's current
-- Assigned Recruiter into it. Nothing is dropped, truncated or overwritten.
-- requirements.recruiter_id is kept (it holds the first/primary recruiter).
-- Re-runnable.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS requirement_recruiters (
  requirement_id  INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  assigned_by     INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (requirement_id, user_id),
  KEY idx_rr_user (user_id),
  CONSTRAINT fk_rr_requirement FOREIGN KEY (requirement_id) REFERENCES requirements(id) ON DELETE CASCADE,
  CONSTRAINT fk_rr_user        FOREIGN KEY (user_id)        REFERENCES users(id)        ON DELETE CASCADE,
  CONSTRAINT fk_rr_assigner    FOREIGN KEY (assigned_by)    REFERENCES users(id)        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing single assignments become the first entry of the new list
INSERT IGNORE INTO requirement_recruiters (requirement_id, user_id)
SELECT id, recruiter_id FROM requirements WHERE recruiter_id IS NOT NULL;

INSERT IGNORE INTO schema_migrations (migration) VALUES ('005_requirement_multi_recruiters');

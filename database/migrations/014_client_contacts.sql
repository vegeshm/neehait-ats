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

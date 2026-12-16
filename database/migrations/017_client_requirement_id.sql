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

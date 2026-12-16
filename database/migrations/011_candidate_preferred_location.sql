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

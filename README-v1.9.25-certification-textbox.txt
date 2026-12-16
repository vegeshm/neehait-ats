NEEHA ATS v1.9.25 - Mandatory Certification as a text area (10 Dec 2026)
========================================================================

What changed
- Requirements Add / Edit form: "Mandatory Certification" is now a full-width
  formatted text box, the same editor as "Additional Client Instructions"
  (bullets, numbering, bold, several lines, paste from Word / email).
  It sits right after Status in "Other details".
- Saved certifications are kept and open in the new box as they are.
- Requirement view window: shown as its own "Mandatory Certification" section.
- Requirements list, Certification column: shown as plain text (long text is
  shortened, hover shows all). The column filter and search still work.
- Job Post Preview / Copy Job Post: "Mandatory Certification" section.
- CSV export: plain text with bullets. Recruiter "updated" email: changes detected as before.
- Candidate certification fields are not changed.
- Until migration 019 is imported the box stays the old one-line field (no errors).

DATABASE: migration 019 (requirements.certification VARCHAR(200) -> MEDIUMTEXT; values kept). Re-runnable.

LIVE (neehaitservices.com, database neehaits_ats) - in this order:
  1. phpMyAdmin -> neehaits_ats -> Import -> LIVE-neehaits_ats-update-v1.9.25.sql -> Go.
     (holds 018 Shift + 019 Certification; fine even if 018 was imported already)
  2. File Manager -> neehait_ats -> upload neehait_ats-v1.9.25-certification-textbox.zip -> Extract (overwrite).
  3. Hard-refresh (Ctrl+F5). The footer should read v1.9.25.
  Import the SQL BEFORE uploading the code.

LOCAL (XAMPP): files already written to C:\xampp\htdocs\neehait_ats.
  phpMyAdmin -> neehait_ats -> Import -> database\migrations\019_requirement_certification_text.sql
  (018 must be imported too; if unsure use database\LOCAL-neehait_ats-catch-up-v1.6-to-v1.9.25.sql).
  Then Ctrl+F5.

Files changed in v1.9.25
  database/migrations/019_requirement_certification_text.sql  (new)
  includes/modules.php     (certification field = rich text, cert_rich_ready() guard)
  assets/js/app.js         (list column, view section, job post)
  includes/bootstrap.php   (APP_VERSION 1.9.25)
Patch zip = every file since v1.9.18 (v1.9.19 - v1.9.24 included). Unsure of the live
version? Use neehait_ats-v1.9.25-FULL.zip (no config, uploads or logs).

NEEHA ATS v1.9.24 - Shift is now a text box (10 Dec 2026)
=========================================================

What changed
- Requirements Add / Edit form, Other details: "Shift" is now a free text box
  instead of a drop-down. Type anything (up to 40 characters), e.g.
  "Night Shift (US hours)". While typing, Day Shift / Night Shift / Rotational Shift /
  General Shift are offered as suggestions; you do not have to pick one.
- Shifts already saved stay as they are. Everything else from v1.9.22 is unchanged
  (view window, list, search, CSV, recruiter email).

DATABASE: no new SQL. The Shift column (migration 018, v1.9.22) is already text.

LIVE (neehaitservices.com) - live is on v1.9.18, so this patch carries every v1.9.19 - v1.9.23 file:
  1. If not done yet: phpMyAdmin -> neehaits_ats -> Import -> LIVE-neehaits_ats-update-v1.9.22.sql
     (migration 018). Import the SQL BEFORE uploading the code.
  2. File Manager -> neehait_ats -> upload neehait_ats-v1.9.24-shift-text.zip -> Extract (overwrite).
  3. Hard-refresh the browser (Ctrl+F5). The footer should read v1.9.24.

LOCAL (XAMPP): files already written to C:\xampp\htdocs\neehait_ats. No SQL needed
(018 must already be imported). Press Ctrl+F5 once.

Files changed in v1.9.24
  includes/modules.php     (Shift field type text, max 40, suggestions)
  includes/bootstrap.php   (APP_VERSION 1.9.24)
Patch zip = the 16 files of v1.9.23 with these updated. Unsure of the live version?
Use neehait_ats-v1.9.24-FULL.zip (no config, uploads or logs).

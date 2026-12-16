NEEHA ATS v1.9.27 - Latest submission first (10 Dec 2026)
=========================================================

What changed
- Client Submissions list now opens sorted by Submitted Date, newest first, so the
  latest submitted candidate is always at the top. The Submitted Date header shows the
  sort arrow; click any header to sort differently. Submissions with the same date and
  time keep the newest-added first.
- The same order is used wherever submissions are listed (e.g. CSV export).

DATABASE: no new SQL.

LIVE (neehaitservices.com) - live is on v1.9.18, so this patch carries every v1.9.19 - v1.9.26 file:
  1. If not done yet: phpMyAdmin -> neehaits_ats -> Import -> LIVE-neehaits_ats-update-v1.9.25.sql
     (migrations 018 + 019). Import the SQL BEFORE uploading the code.
  2. File Manager -> neehait_ats -> upload neehait_ats-v1.9.27-submissions-latest-first.zip -> Extract (overwrite).
  3. Hard-refresh (Ctrl+F5). The footer should read v1.9.27.

LOCAL (XAMPP): files already written. No new SQL. Press Ctrl+F5.

Files changed in v1.9.27
  includes/modules.php     (submissions default sort = Submitted Date, descending)
  includes/bootstrap.php   (APP_VERSION 1.9.27)
Patch zip = every file since v1.9.18. Unsure of the live version? Use neehait_ats-v1.9.27-FULL.zip.

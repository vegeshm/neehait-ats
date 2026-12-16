NEEHA ATS v1.9.26 - Submitted Date on the Submissions list (10 Dec 2026)
=======================================================================

What changed
- Client Submissions list: new column "Submitted Date" (after End Client) showing the
  date the profile was submitted, with the time underneath. Click the header to sort
  by it (newest / oldest first).
- The list can also be filtered by date through the address bar / API:
  submitted_from=YYYY-MM-DD and submitted_to=YYYY-MM-DD (used by future filters).
- CSV export already had the "Submitted At" column (unchanged).

DATABASE: no new SQL in this release (uses the existing submissions.submitted_at).

LIVE (neehaitservices.com) - live is on v1.9.18, so this patch carries every v1.9.19 - v1.9.25 file:
  1. If not done yet: phpMyAdmin -> neehaits_ats -> Import -> LIVE-neehaits_ats-update-v1.9.25.sql
     (migrations 018 + 019). Import the SQL BEFORE uploading the code.
  2. File Manager -> neehait_ats -> upload neehait_ats-v1.9.26-submitted-date.zip -> Extract (overwrite).
  3. Hard-refresh (Ctrl+F5). The footer should read v1.9.26.

LOCAL (XAMPP): files already written to C:\xampp\htdocs\neehait_ats. No new SQL
(018 and 019 must be imported). Press Ctrl+F5.

Files changed in v1.9.26
  assets/js/app.js         (Submitted Date column)
  includes/modules.php     (sort key 'submitted' and date filter on s.submitted_at)
  includes/bootstrap.php   (APP_VERSION 1.9.26)
Patch zip = every file since v1.9.18. Unsure of the live version? Use neehait_ats-v1.9.26-FULL.zip.

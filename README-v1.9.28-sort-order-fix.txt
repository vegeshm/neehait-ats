NEEHA ATS v1.9.28 - Fix: lists opened oldest-first (10 Dec 2026)
================================================================

Problem
- Client Submissions opened with the OLDEST submission at the top, although the
  default order is "latest submitted first" (v1.9.27). Cause: on first load the page
  sends an empty sort direction, and the server read "empty" as ascending instead of
  using the module's default (newest first). This bug existed before v1.9.27 too and
  also affected Placements (default: newest start date first).

Fix
- An empty or unknown sort now means the module's default order:
    Submissions  -> Submitted Date, newest first
    Placements   -> Start date, newest first
    Requirements / Candidate Tracker -> newest first (unchanged)
    Clients      -> name A-Z (unchanged)
- Clicking a column header works as before.

DATABASE: no new SQL.

LIVE: File Manager -> neehait_ats -> upload neehait_ats-v1.9.28-sort-order-fix.zip -> Extract (overwrite).
      Ctrl+F5. Footer should read v1.9.28. (Live is already on v1.9.27, so only
      includes/crud.php and includes/bootstrap.php really change.)
LOCAL (XAMPP): files already written. Ctrl+F5.

Files changed in v1.9.28
  includes/crud.php        (default sort direction when the list sends an empty one)
  includes/bootstrap.php   (APP_VERSION 1.9.28)
Patch zip = every file since v1.9.18. Unsure of the live version? Use neehait_ats-v1.9.28-FULL.zip.

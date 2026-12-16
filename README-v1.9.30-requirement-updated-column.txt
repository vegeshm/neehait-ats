NEEHA ATS v1.9.30 - Requirements "Updated" column, latest activity first (14 Dec 2026)
=====================================================================================

What changed (Requirements list)
- New "Updated" column right after "Created": date and time of the last saved change,
  same format as Created (e.g. 14 Dec 2026 / 12:35). Never updated = "—".
- The list is ordered by latest activity: COALESCE(updated_at, created_at) DESC, id DESC.
  A new requirement and a just-edited requirement both go to the top.
  The Updated column shows as the sorted column on first load; click any other header to
  sort by it as before (Created still sorts by the created date only).
- updated_at is set to NOW() when:
    * a requirement is saved from the Edit form (even if only recruiters changed),
    * the status is changed in the list drop-down (inline AJAX),
    * a bulk "Change status" / "Reassign" is applied to ticked requirements.
  created_at is never changed. Choosing the same status again changes nothing.
- After an inline status change the list reloads by itself, so the row moves up and
  its Updated date shows (same page, filters and sort kept).
- The filter row under "Updated" has the same date ranges as Created
  (Today / Last 7 / 30 / 90 days / Custom); it matches requirements that were edited
  in that range.
- Search, column filters, paging, CSV export, row actions, bulk actions unchanged.
  The Dashboard requirements table also shows the Updated column and the same order.

DATABASE: migration 020_requirement_updated_at.sql (re-runnable)
- requirements.updated_at already exists on every install (since v1.0) as
  "NOT NULL ON UPDATE CURRENT_TIMESTAMP". 020 checks the column:
    * missing  -> ADD updated_at DATETIME NULL
    * present  -> MODIFY to DATETIME NULL, no automatic ON UPDATE (values kept), so only
                  real edits saved by the app move it.
- First run only: requirements that were never edited (updated_at = created_at, within
  2 seconds) get updated_at = NULL, so they show "—". Edited ones keep their date.
- Nothing dropped; created_at untouched. Recorded in schema_migrations.
- If the code is uploaded before the SQL, the page still works (unchanged rows show "—"),
  but import the SQL first as usual.

LIVE: 1. cPanel phpMyAdmin -> database neehaits_ats -> Import LIVE-neehaits_ats-update-v1.9.30.sql
         (contains 018 + 019 + 020, all safe to run again).
      2. Upload neehait_ats-v1.9.30-requirement-updated-column.zip into neehait_ats -> Extract (overwrite).
      3. Ctrl+F5. Footer should read v1.9.30.
LOCAL (XAMPP): files already written. Import database/migrations/020_requirement_updated_at.sql
      in phpMyAdmin (db neehait_ats), or the full LOCAL-neehait_ats-catch-up-v1.6-to-v1.9.30.sql. Ctrl+F5.

Files changed in v1.9.30
  includes/modules.php        (Updated value last_updated_at, sort key 'updated', default sort, date filter)
  includes/crud.php           (Edit save sets updated_at = NOW() for requirements)
  includes/interviews.php     (bulk status / recruiter change sets updated_at)
  ajax/crud.php               (inline status change sets updated_at)
  assets/js/app.js            (Updated column; reload after inline status)
  assets/js/datatables-grid.js (Updated date filter; filter label)
  includes/bootstrap.php      (APP_VERSION 1.9.30)
  database/migrations/020_requirement_updated_at.sql (new)
Patch zip = every file since v1.9.18. Unsure of the live version? Use neehait_ats-v1.9.30-FULL.zip.

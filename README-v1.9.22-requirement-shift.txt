NEEHA ATS v1.9.22 - Shift on Client Requirements (9 Dec 2026)
=============================================================

What changed
- Requirements Add / Edit form, "Other details" section: new optional drop-down
  "Shift" (next to Openings) with
    — Not specified —   (default, saves nothing)
    Day Shift
    Night Shift
    Rotational Shift
    General Shift
- Shown in: the requirement view window (after Work mode), the Requirements list
  (under the Location, when set), Job Post Preview / Copy Job Post, CSV export
  (column "Shift", after Work Mode) and CSV import (column "Shift", any letter case),
  and the recruiter notification email ("Shift" line; changing it sends the
  "Requirement updated" email like other fields).
- Search: the main search box and the Location column filter also match the shift
  (e.g. type "night").
- Until migration 018 is imported the app works as before and simply hides Shift.
- Cumulative: also contains every v1.9.19, v1.9.20 and v1.9.21 file, because live is still on v1.9.18.

DATABASE: migration 018 (adds requirements.shift VARCHAR(40) NULL). Nothing is dropped. Re-runnable.

LIVE (neehaitservices.com, database neehaits_ats) - in this order:
  1. cPanel -> phpMyAdmin -> select neehaits_ats -> Import -> LIVE-neehaits_ats-update-v1.9.22.sql -> Go.
  2. File Manager -> neehait_ats -> upload neehait_ats-v1.9.22-shift.zip -> Extract (overwrite).
  3. Hard-refresh the browser (Ctrl+F5). The footer should read v1.9.22.
  Import the SQL BEFORE uploading the code.

LOCAL (XAMPP, database neehait_ats)
  The files are already written to C:\xampp\htdocs\neehait_ats.
  phpMyAdmin -> neehait_ats -> Import -> database\migrations\018_requirement_shift.sql
  (or LOCAL-neehait_ats-catch-up-v1.6-to-v1.9.22.sql, which holds 007-018, if unsure).

Files (patch zip neehait_ats-v1.9.22-shift.zip, upload into neehait_ats and extract)
  database/migrations/018_requirement_shift.sql   (new)
  includes/modules.php              (Shift field, SHIFTS list, shift_ready() guard, search)
  includes/crud.php                 (CSV column, optional drop-down support, import letter case)
  includes/mailer.php               (Shift in recruiter email + change detection)
  includes/bootstrap.php            (APP_VERSION 1.9.22)
  assets/js/app.js                  (form drop-down, list, view, job post; also v1.9.19/1.9.20)
  assets/css/app.css                (v1.9.21)
  assets/js/activity-report.js      (v1.9.20)
  assets/js/activity.js             (v1.9.20)
  assets/js/candidate-db.js         (v1.9.19 / v1.9.20)
  assets/js/datatables-grid.js      (v1.9.20)
  assets/js/email-log.js            (v1.9.20)
  assets/js/users.js                (v1.9.21)
  modules/activity/index.php        (v1.9.20)
  modules/reports/activity.php      (v1.9.20)
  modules/users/index.php           (v1.9.20)

The patch assumes the site is on v1.9.18 or later. If unsure, use
neehait_ats-v1.9.22-FULL.zip (all app files; no config, uploads or logs, so
config/config.php and config/mail.php are not touched).

Quick check
1. Requirements -> Add: "Shift" appears in Other details; pick Night Shift, save.
2. The list shows "Night Shift" under the location; the eye (view) window shows Shift.
3. Export CSV has a "Shift" column. The recruiter email (Email Log) has a "Shift" line.

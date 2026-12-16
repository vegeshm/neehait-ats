NEEHA ATS v1.9.29 - Mandatory Certification back to a text box, no limit (10 Dec 2026)
=====================================================================================

What changed (reverts the v1.9.25 editor)
- Requirements Add / Edit form: "Mandatory Certification" is a normal one-line text
  box again, back in its old place (next to Industry in Other details).
- No length limit: type as much as you need (the column is MEDIUMTEXT since migration 019).
- Values saved with the v1.9.25 editor (bullets) open in the box as one line,
  e.g. "AWS SA, PCNSE", and are saved as plain text the next time the requirement is saved.
- View window: back in the details list. Job Post: back on the "Mandatory Certification:" line.
  List column and CSV export show plain text.

DATABASE: no new SQL. Migration 019 (from v1.9.25) is still needed for "no limit";
without it the box keeps the old 200-character limit.

LIVE: if 019 is not imported yet, import LIVE-neehaits_ats-update-v1.9.25.sql first (re-runnable).
      Then upload neehait_ats-v1.9.29-certification-plain-text.zip into neehait_ats -> Extract (overwrite).
      Ctrl+F5. Footer should read v1.9.29.
LOCAL (XAMPP): files already written. Ctrl+F5 (019 must be imported for no limit).

Files changed in v1.9.29
  includes/modules.php     (certification = text, no max once 019 is in)
  assets/js/app.js         (form/list/view/job post plain text)
  ajax/crud.php            (CSV export converts old editor values to text)
  includes/bootstrap.php   (APP_VERSION 1.9.29)
Patch zip = every file since v1.9.18. Unsure of the live version? Use neehait_ats-v1.9.29-FULL.zip.

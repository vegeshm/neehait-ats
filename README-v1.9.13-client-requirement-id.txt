Neeha IT ATS v1.9.13 - Optional "Requirement ID" (client's own ID) on requirements
==================================================================================
This release also contains v1.9.12 (inline status drop-down, newest requirements first),
so it can go straight onto a v1.9.11 site.

WHAT CHANGED
- Add / Edit Requirement: new optional text field "Requirement ID", placed before
  "Direct Client / Submit To". Use it for the client's own requirement / job ID
  (e.g. JR-77821). Up to 100 characters. Leave it empty if the client has none.
  Our own NEEHA-REQ-#### code is unchanged and is still created automatically.
- List: shown under the job title as "Client ID: JR-77821".
- Search box and the filter under the "Requirement" column also find this ID.
- View Requirement: "Client requirement ID" row. CSV export: "Client Requirement ID"
  column (CSV import accepts the same header).
- Recruiter email lists "Client Requirement ID"; changing it counts as an update.
- Email profile to client: subject uses the client's ID when saved, and the body says
  "(your ref. JR-77821, our ref. NEEHA-REQ-0007)".

DATABASE - migration 017 (adds requirements.client_req_id, nullable; nothing dropped,
re-runnable). Until it is imported the app keeps working; the field just stays hidden.

FILES (10)
  includes/bootstrap.php        (version 1.9.13)
  includes/modules.php          (new field, search, reqid_ready())
  includes/crud.php             (CSV export / import)
  includes/mailer.php           (recruiter email)
  includes/client-email.php     (client email subject / body)
  ajax/crud.php                 (v1.9.12 inline status)
  assets/js/app.js              (list, view; v1.9.12 drop-down)
  assets/js/datatables-grid.js  (v1.9.12 default sort)
  assets/css/app.css            (v1.9.12 drop-down style)
  database/migrations/017_client_requirement_id.sql

INSTALL - LIVE (neehaitservices.com/neehait_ats)
1. cPanel -> phpMyAdmin -> database neehaits_ats -> Import ->
   LIVE-neehaits_ats-update-v1.9.13.sql -> Go.   (Do this FIRST.)
2. Back up public_html/neehait_ats, upload neehait_ats-v1.9.13-client-requirement-id.zip
   there with File Manager and Extract (overwrite). Live must be on v1.9.11 or v1.9.12;
   if unsure use neehait_ats-v1.9.13-FULL.zip (no config/config.php or config/mail.php inside).
3. Ctrl+F5. Footer shows v1.9.13.

LOCAL XAMPP
- Files are already copied into C:\xampp\htdocs\neehait_ats.
- phpMyAdmin -> neehait_ats -> Import ->
  C:\xampp\htdocs\neehait_ats\database\migrations\017_client_requirement_id.sql -> Go.

TESTED (PHP 8.3 + MariaDB 10.11, Chromium)
- Before 017: list and form work, field hidden. 017 imported twice without errors.
- After 017: field sits before Direct Client; saved JR-77821; shown in list and view;
  found by search box and Requirement column filter; in CSV export. No JS errors.

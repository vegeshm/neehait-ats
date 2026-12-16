Neeha IT ATS v1.9.14 - Add Candidate from a requirement, with automatic client submission
=========================================================================================
Includes v1.9.12 (inline requirement status, newest first) and v1.9.13 (client Requirement ID).

WHAT CHANGED
1. Client Requirements: a "+ Add Candidate" button under "Candidate DB" on every row.
   Shown to users whose role has Candidates -> Add AND Submissions -> Add.
2. It opens the normal Add Candidate (Candidate Tracker) form in a pop-up on the same page:
   - Requirement is pre-selected and locked to the row you clicked; the client panel shows
     Submit To / End client / Payroll from the database.
   - Assigned Recruiter defaults to the requirement's recruiter (recruiters always get themselves).
   - Same fields, resume reading, validations and duplicate checks as Add Candidate.
   - Extra box "Client submission": Submission status (default Submitted, the app's existing
     default) and optional Next follow-up.
3. "Save & Submit" saves, in ONE database transaction:
   - Candidate Database profile (new, or the existing one after you confirm "Use existing profile")
   - Candidate Tracker entry linked to the requirement
   - Client Submission (candidate + requirement + client from the requirement's routing rule)
   - submission history, candidate status -> Submitted, activity log, "new candidate" email
   If the submission is refused, NOTHING is saved and the reason is shown in the form.
   Duplicate rules (unchanged, all enforced):
   - same email / phone as a CDB profile -> asked to reuse that profile (no second profile)
   - same person already on this requirement -> refused
   - same person sent to the same client / end client in the last N days (Settings,
     default 90) -> recruiters are refused; managers can submit again with a reason
   Success: green message "CAN-00001 Priya Sharma added and submitted to Unity Minds
   (SUB-00001, Submitted).", pop-up closes, the list refreshes by AJAX (no page reload).
4. Client Submissions list: newest first (already the default), and the inline status
   drop-down now has the same coloured style as Requirements, locks while saving and goes
   back to the old value on an error. "Joined" still offers to record the placement.

Note: a refused attempt can use up a number, so codes may skip (e.g. CAN-00001, CAN-00003).

DATABASE
- No new SQL. Needs migration 017 from v1.9.13 (LIVE-neehaits_ats-update-v1.9.13.sql)
  if you have not imported it yet.

FILES (11, cumulative since v1.9.11)
  includes/bootstrap.php (1.9.14), includes/modules.php, includes/crud.php, includes/mailer.php,
  includes/client-email.php, includes/footer.php, ajax/crud.php, assets/js/app.js,
  assets/js/datatables-grid.js, assets/css/app.css, database/migrations/017_client_requirement_id.sql

INSTALL - LIVE
1. If not done: phpMyAdmin -> neehaits_ats -> Import LIVE-neehaits_ats-update-v1.9.13.sql.
2. Back up public_html/neehait_ats, upload neehait_ats-v1.9.14-add-candidate-submission.zip there
   and Extract (overwrite). Live must be on v1.9.11 or later; otherwise use
   neehait_ats-v1.9.14-FULL.zip (no config/config.php or config/mail.php inside).
3. Ctrl+F5. Footer shows v1.9.14.

TESTED (PHP 8.3 + MariaDB 10.11, Chromium)
- Admin: Add Candidate on NEEHA-REQ-0004 -> CAN/CDB/SUB created and linked, candidate status
  Submitted, pop-up closed, row shows Pipeline link.
- Same person, same requirement -> refused. Same person, other requirement of the same
  client -> manager reason prompt -> saved with the reason in the submission history.
- Recruiter: same case refused, and nothing was saved (rollback checked in the database).
  Recruiter posting for a requirement not assigned to them -> 404.
- Submissions list: newest first, inline status change saved and coloured. No JS errors.

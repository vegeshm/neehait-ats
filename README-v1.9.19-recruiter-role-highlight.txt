Neeha IT ATS - v1.9.19 Recruiter / Role / Job Role highlight
=============================================================
Date: 09-12-2026. No database change (no SQL to import).

What changed
- Role / Job Role is shown as a blue badge, and Recruiter as a purple
  badge with a person icon, everywhere they appear:
  * Requirements list: job title (blue), assigned recruiters (purple)
  * Candidate Tracker list: Role column (blue), Recruiter column (purple)
  * Submissions list: requirement title (blue), Recruiter (purple)
  * Placements list: requirement title (blue), Recruiter (purple)
  * View windows of requirements, candidates, submissions and placements:
    Job title / Requirement (blue), Assigned recruiter(s) / Recruiter (purple)
  * Candidate Database: Designation in the list, "Role" (job role) in the
    profile, and the Requirement history table (role blue, recruiter purple)
- "Unassigned" shows as a grey badge.
- App version 1.9.19 so browsers load the new CSS/JS straight away.

Files in this zip (upload into the neehait_ats folder, keep the paths)
- assets/css/app.css
- assets/js/app.js
- assets/js/candidate-db.js
- includes/bootstrap.php

Live install (cPanel)
1. File Manager -> public_html/neehait_ats -> Upload this zip.
2. Extract it there (overwrite). Delete the zip afterwards.
3. Open the Candidates page and press Ctrl+F5 once.

Undo: re-upload the v1.9.18 copies of the same four files.

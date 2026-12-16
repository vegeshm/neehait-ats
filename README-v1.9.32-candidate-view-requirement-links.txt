NEEHA ATS v1.9.32 - Requirement ID links in View Candidate
==========================================================
Date: 15-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
In the candidate details window (Candidate Tracker -> eye icon / View), the
Requirement ID is now a link in two places:
   - the "Requirement" row (e.g. NEEHA-REQ-0056 - Java Developer)
   - the "Submissions" table, Requirement column
Each opens modules/requirements/index.php?requirement=ID in a NEW TAB
(target="_blank" rel="noopener noreferrer"), with the ID in the search box and only
that requirement shown (exact match), exactly like the tracker list links from v1.9.31.
The candidate window stays open in the original tab.
Users without "Requirements - View" permission see the ID as plain text.

FILES CHANGED IN v1.9.32 (2 files)
   assets/js/app.js          candidate view uses ATS.reqLink() for Requirement IDs
   includes/bootstrap.php    APP_VERSION 1.9.32

THE PATCH ZIP (neehait_ats-v1.9.32-candidate-view-requirement-links.zip)
   Cumulative since live v1.9.18 (same 20 files as the v1.9.30/v1.9.31 patches).
   Live already on v1.9.31: upload just the 2 files above.
   Live on v1.9.30: upload the 5 v1.9.31 files (app.js, app.css, includes/crud.php,
   includes/modules.php, includes/bootstrap.php) - or simply the whole patch.
   Live below v1.9.30: import LIVE-neehaits_ats-update-v1.9.30.sql FIRST, then the patch.
   Press Ctrl+F5 once after uploading.

TESTED (local copy, PHP 8 + MariaDB + Chrome)
   - View of a candidate on NEEHA-REQ-0056 with one submission: both IDs are links
     with target=_blank and rel="noopener noreferrer".
   - Clicking opened a new tab: search box NEEHA-REQ-0056, "Showing 1-1 of 1
     (filtered from 61)"; the candidate window stayed open. No JavaScript errors.

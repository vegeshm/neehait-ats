NEEHA ATS v1.9.33 - Requirement ID links on Submissions and Placements
======================================================================
Date: 15-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
Requirement IDs (e.g. NEEHA-REQ-0056) are now links on:
   - Submissions list (modules/submissions/index.php), Requirement column
   - Submission View window, "Requirement" row
   - Placements list (Client / Requirement column) and Placement View window
Each opens modules/requirements/index.php?requirement=ID in a NEW TAB
(target="_blank" rel="noopener noreferrer") with the ID in the search box and only
that requirement shown (exact match). Same behaviour as the Candidate Tracker list
(v1.9.31) and the View Candidate window (v1.9.32). The original tab is unchanged.
Users without "Requirements - View" permission see the ID as plain text.

FILES CHANGED IN v1.9.33 (2 files)
   assets/js/app.js          Submissions/Placements list + View use ATS.reqLink()
   includes/bootstrap.php    APP_VERSION 1.9.33

THE PATCH ZIP (neehait_ats-v1.9.33-submissions-requirement-links.zip)
   Cumulative since live v1.9.18 (same 20 files as the v1.9.30-v1.9.32 patches).
   Live on v1.9.31 or v1.9.32: upload just the 2 files above.
   Live on v1.9.30: also upload assets/css/app.css, includes/crud.php, includes/modules.php
   (or simply the whole patch). Below v1.9.30: import LIVE-neehaits_ats-update-v1.9.30.sql FIRST.
   Press Ctrl+F5 once after uploading (footer should read v1.9.33).

TESTED (local copy, PHP 8 + MariaDB + Chrome)
   - Submissions list: NEEHA-REQ-0056 is a link (target=_blank, rel=noopener noreferrer).
   - Submission View: Requirement row link opened a new tab, search NEEHA-REQ-0056,
     "Showing 1-1 of 1 (filtered from 61)". Placements page loads. No JavaScript errors.

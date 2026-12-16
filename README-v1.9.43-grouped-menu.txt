NEEHA ATS v1.9.43 - Left menu grouped into sections
===================================================
Date: 16-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
The left menu is now grouped under headings, with a brand at the top:
   OVERVIEW        Dashboard
   RECRUITMENT     Requirements, Candidate Tracker, Candidate Database,
                   Submissions, Placements, Clients
   REPORTING       Reports, Activity Report, Email Log
   ADMINISTRATION  Users, Roles & Permissions, Activity Logs, Settings
   - The current page is a blue pill. New icons match the headings.
   - "Candidates" is now labelled "Candidate Tracker" (same as its page title).
   - My Profile is removed from the left menu; it is in the user menu at the
     top right (with Change password and Sign out).
   - Permissions unchanged: users only see the items they may open, and a
     heading is hidden when none of its items are allowed (a recruiter without
     admin rights sees no ADMINISTRATION heading).
   - Hide / Show menu button still works: hidden = icons only, headings become
     thin divider lines, the name shows on mouse over.
   - Tablets and phones: the menu is the horizontal bar at the top, as before.
   - The tagline under the app name is no longer shown in the menu.

FILES CHANGED IN v1.9.43 (3 files)
   includes/sidebar.php
   includes/bootstrap.php      (APP_VERSION 1.9.43)
   assets/css/app.css          (new block at the end, "v1.9.43")

THIS PATCH ZIP IS CUMULATIVE SINCE v1.9.38 (also holds v1.9.39-v1.9.42 files):
   dashboard.php, ajax/dashboard.php, assets/js/dashboard.js, assets/js/reports.js,
   includes/header.php, includes/reports.php, modules/reports/index.php

INSTALL (live, cPanel)
   1. File Manager -> neehait_ats folder -> Upload neehait_ats-v1.9.43-grouped-menu.zip
   2. Extract into neehait_ats (overwrite). config/ is not in the zip.
   3. Hard refresh the browser (Ctrl+F5).

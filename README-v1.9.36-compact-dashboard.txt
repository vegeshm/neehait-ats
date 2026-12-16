NEEHA ATS v1.9.36 - Compact Dashboard
=====================================
Date: 15-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
The Dashboard is about 40% shorter (test page: 3,225px -> 1,953px tall at 1440px wide;
phone 5,786px -> 3,430px). Nothing was removed.
   - Count cards: smaller (number 24px instead of 30px, less padding).
   - Upcoming Interviews, Candidates to Contact and Follow-ups Due now sit side by side
     in one row (were two rows). Each list scrolls inside its box after about 270px.
   - Submission Pipeline, Submissions per Month and Recent Activity share one row;
     charts are 180px tall (were 260px).
   - Priority Requirements and Recent Submissions tables: smaller text and cell padding.
   - Smaller titles, gaps and contact buttons on the Dashboard only. Other pages unchanged.
   - Narrower screens: the rows drop to 2 columns and then 1; phones show cards 2 per row.

FILES CHANGED IN v1.9.36 (3 files)
   dashboard.php             New compact layout (3 lists in one row, charts + activity in one row)
   assets/css/app.css        Compact Dashboard styles (end of file)
   includes/bootstrap.php    APP_VERSION 1.9.36

THE PATCH ZIP (neehait_ats-v1.9.36-compact-dashboard.zip)
   Cumulative since live v1.9.18 (the 23 files of the v1.9.35 patch + dashboard.php).
   Live on v1.9.35: upload just the 3 files above.
   Live on v1.9.34: also upload includes/header.php and includes/sidebar.php.
   Below v1.9.30: import LIVE-neehaits_ats-update-v1.9.30.sql FIRST, then the whole patch.
   Press Ctrl+F5 once after uploading (footer should read v1.9.36).

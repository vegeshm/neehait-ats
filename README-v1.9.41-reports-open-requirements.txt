NEEHA ATS v1.9.41 - Reports: Open Requirements table with pages
===============================================================
Date: 16-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
Reports > "Open Requirements (oldest and without submissions first)" is now a
DataTable:
   - Shows 5 requirements per page with page buttons (1 2 3 ... Next) below.
   - "5 per page" drop-down to switch to 10, 25 or 50.
   - Search box to find a requirement, client or job title.
   - Order is unchanged: requirements with no submissions first, then oldest.
     Click a column header to sort by it; reload the page to get the default back.
   - The list now includes up to 1000 active requirements (it stopped at 25 before).
     Export CSV includes the same rows.

FILES CHANGED IN v1.9.41 (5 files)
   modules/reports/index.php   Loads DataTables on the Reports page
   assets/js/reports.js        Open Requirements table as a DataTable (5 per page)
   includes/reports.php        Open Requirements limit 25 -> 1000
   assets/css/app.css          Search box / spacing for this table (end of file)
   includes/bootstrap.php      APP_VERSION 1.9.41

THE PATCH ZIP (neehait_ats-v1.9.41-reports-open-requirements.zip)
   Cumulative since v1.9.38: also contains the v1.9.39 Dashboard and v1.9.40 theme
   files (dashboard.php, assets/js/dashboard.js, ajax/dashboard.php,
   includes/header.php), 9 files in all.
   Upload into public_html/neehait_ats with cPanel File Manager, Extract, overwrite.
   Needs live at v1.9.37 or later. No SQL. config/config.php and config/mail.php are
   not included. Press Ctrl+F5 once after uploading (footer should read v1.9.41).

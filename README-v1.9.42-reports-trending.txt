NEEHA ATS v1.9.42 - Reports page in the "trending" one-screen style
===================================================================
Date: 16-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
Reports now looks like the Dashboard and fits one desktop screen with no page
scrolling (tested at 1920x950, 1600x900, 1440x800, 1366x657 and 1280x720).
Nothing was removed: every number, table and CSV export is still there.

   - Period bar: quick buttons (30 days, 90 days, This month, Last month,
     This year, 12 months) plus From / To dates.
   - 4 KPI cards (Submitted, Interviewed, Selected, Joined) with:
       * a green / red chip: change against the previous period of the same
         length (for example the 90 days before),
       * a small line of the numbers per month,
       * the rate of submitted.
   - "By Month" chart (Submitted, Interviewed, Joined lines) with Export CSV,
     and a "Funnel" tab with the Submitted > Interviewed > Selected > Joined >
     Rejected bars.
   - "Speed" tab (new requirements, average time to first submission, average
     time to fill) and "Interviews" tab (totals and results).
   - Tables in tabs: Recruiters (or My Performance), Clients, Open Requirements.
     Each has a search box, page buttons, sortable headers and Export CSV.
     They show 5 rows per page; on a small laptop screen (1366x657 and similar)
     they show 3 or 4 rows per page so the page still does not scroll.
     Interview / Selection / Join % now sit next to their counts.
   - The "i" next to the period explains how the numbers are counted.
   - Tablets and phones: the boxes stack and the page scrolls as before.

FILES CHANGED IN v1.9.42 (5 files)
   modules/reports/index.php   New layout
   assets/js/reports.js        KPI trends, chart, funnel, tabs, tables
   includes/reports.php        Adds the previous-period totals for the trend chips
   assets/css/app.css          Reports block at the end of the file
   includes/bootstrap.php      APP_VERSION 1.9.42

THE PATCH ZIP (neehait_ats-v1.9.42-reports-trending.zip)
   Cumulative since v1.9.38: also contains the v1.9.39 Dashboard and v1.9.40 theme
   files (dashboard.php, assets/js/dashboard.js, ajax/dashboard.php,
   includes/header.php), 9 files in all. It replaces the v1.9.41 zip.
   Upload into public_html/neehait_ats with cPanel File Manager, Extract, overwrite.
   Needs live at v1.9.37 or later. No SQL. config/config.php and config/mail.php are
   not included. Press Ctrl+F5 once after uploading (footer should read v1.9.42).

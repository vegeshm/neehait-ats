NEEHA ATS v1.9.40 - "Trending" look across the whole portal
===========================================================
Date: 16-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
The modern look of the v1.9.39 Dashboard now runs through every page: Requirements,
Candidates, Candidate Database, Submissions, Pipeline Board, Placements, Clients,
Reports, Activity Report, Email Log, Users, Roles, Activity Logs, Settings, My Profile,
the add/edit/view pop-ups and the login pages. Visual change only; nothing was
removed or moved, and every button and filter works as before.

   - Page titles show their menu icon in a soft blue tile.
   - Search and filter rows sit in a white bar; search boxes have a magnifier icon.
   - Buttons: blue gradient main buttons with a soft shadow; white outlined
     secondary buttons (Clear filters, Export CSV, Import CSV...).
   - Boxes and tables: rounder corners, lighter shadows, softer header row, rows
     highlight on mouse over, ticked rows stay light blue.
   - Status labels and client names are rounded "pills".
   - Count cards (Email Log, Reports, Placements, Activity Report) get a coloured
     left edge like the Dashboard cards.
   - Text boxes and drop-downs: rounded, with a blue glow when you type in them.
   - Daily / Weekly / Monthly switch looks like the Dashboard tabs.
   - Left menu: the open page is highlighted with a blue gradient.
   - Pop-ups: blurred background, title and buttons separated by thin lines.
   - Pipeline Board: cleaner columns and cards that lift on mouse over.

FILES CHANGED IN v1.9.40 (3 files)
   assets/css/app.css        Portal theme (new block at the end of the file)
   includes/header.php       Page icon next to the page title
   includes/bootstrap.php    APP_VERSION 1.9.40

THE PATCH ZIP (neehait_ats-v1.9.40-portal-theme.zip)
   Cumulative since v1.9.38: also contains the v1.9.39 Dashboard files
   (dashboard.php, assets/js/dashboard.js, ajax/dashboard.php), 6 files in all.
   Upload into public_html/neehait_ats with cPanel File Manager, Extract, overwrite.
   Needs live at v1.9.37 or later. No SQL. config/config.php and config/mail.php are
   not included. Press Ctrl+F5 once after uploading (footer should read v1.9.40).

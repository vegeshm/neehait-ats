NEEHA ATS v1.9.39 - One-screen "trending" Dashboard
==================================================
Date: 16-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
The Dashboard was redesigned as a modern one-screen overview. On a desktop or laptop
screen (1280 x 720 and larger) the whole Dashboard fits the window: the page no longer
scrolls. A list that is longer than its box scrolls inside that box only.

  1. Count cards (top row) - now with trends
     - Active Requirements, Candidates, Submissions, Interview / Selected (same numbers,
       same links as before), each with its own colour and icon.
     - Green / red chip: up or down % for the last 30 days compared with the 30 days
       before (new requirements, new candidates, submissions, moves to Interview/Selected).
     - Small line (sparkline): the same count week by week for the last 8 weeks.
     - Bottom line, e.g. "16 new - last 30 days". Mouse over shows both 30-day numbers.
  2. Submissions Trend - area chart of the last 6 months, with "This month N" and the
     change against last month.
  3. Submission Pipeline - one bar per status with count and share %, the total, and the
     % of submissions that reached Interview or later.
  4. Today's work - Upcoming Interviews / Candidates to Contact / Follow-ups Due are now
     tabs in one box, with a count on each tab (red count = interviews waiting for
     feedback). Call / WhatsApp / Email buttons work as before.
  5. Priority Requirements / Recent Submissions - tabs in one box, 5 latest rows each,
     key columns only, row actions (view, edit, status, delete...) as before.
     "View all ->" opens the full list.
  6. Recent Activity - with a coloured dot per module and "2 h ago" style times
     (mouse over for the exact date and time).
  - Greeting under the title: "Good morning, <name> - <today's date>".
  - Tablets and phones: the boxes stack and the page scrolls as before.
  - The left menu stays in place on the Dashboard (scrolls by itself if it is taller
    than the screen). Other pages are unchanged.

FILES CHANGED IN v1.9.39 (5 files)
   dashboard.php             New layout (cards, charts, tabs)
   assets/js/dashboard.js    Trends, sparklines, pipeline bars, tabs, chart
   ajax/dashboard.php        Adds 30-day / 8-week trend numbers for the cards (read only)
   assets/css/app.css        One-screen Dashboard styles (end of file; replaces the
                             v1.9.36 compact Dashboard block)
   includes/bootstrap.php    APP_VERSION 1.9.39

UPLOAD TO LIVE (cPanel File Manager -> public_html/neehait_ats)
   Upload neehait_ats-v1.9.39-trending-dashboard.zip, Extract, overwrite.
   Needs live at v1.9.37 or later (app.css contains everything up to v1.9.39).
   No SQL. config/config.php and config/mail.php are not included.
   Press Ctrl+F5 once after uploading (footer should read v1.9.39).

NEEHA ATS v1.9.34 - Hide / show left menu + icon buttons in list rows
=====================================================================
Date: 15-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
1. Left menu Hide / Show button (top of the menu, next to NEEHA ATS)
   - Shown (default): icon + menu name, as before but with clean line icons.
   - Hidden: a narrow bar with icons only. Move the mouse over an icon (or Tab to it)
     and the menu name appears beside it. Sign out also becomes an icon.
   - The choice is remembered in each browser, on every page, after sign-out too.
   - Phones and tablets under 900px wide keep the top menu bar (no button there).
   - Tables get the extra width when the menu is hidden.

2. Icons with hover tooltips instead of text labels in list rows
   - Client Requirements rows: "Candidate DB", "+ Add Candidate" and "Pipeline" are now
     icon buttons (database, add-person in blue, pipeline board) next to View / Edit /
     Delete, 3 per line so the Actions column is no wider than before.
   - Reports > Requirement ageing: "Pipeline" is a pipeline icon.
   - Client status links window: Copy / Open / Turn off are icons.
   - Interviews list (View Candidate / Submission): "Edit / record feedback" is a pencil icon.
   (View / Edit / Delete / Email / Interview / Status link and the Users page were already icons.)
   Every icon shows its full name on mouse over and has an aria-label for screen readers.

FILES CHANGED IN v1.9.34 (6 files)
   includes/sidebar.php      Menu icons, Hide/Show button, tooltips
   includes/header.php       Applies the saved Hidden state before the page draws (no flicker)
   assets/css/app.css        Collapsed menu + tooltip styles, icon button variants
   assets/js/app.js          Row icons (ATS.iconBtn / ATS.iconLink), links window, interviews
   assets/js/reports.js      Pipeline icon
   includes/bootstrap.php    APP_VERSION 1.9.34

THE PATCH ZIP (neehait_ats-v1.9.34-sidebar-toggle-row-icons.zip)
   Cumulative since live v1.9.18 (the 20 files of the v1.9.30-v1.9.33 patches + 3 new:
   includes/sidebar.php, includes/header.php, assets/js/reports.js).
   Live on v1.9.30-v1.9.33: upload just the 6 files above.
   Below v1.9.30: import LIVE-neehaits_ats-update-v1.9.30.sql FIRST, then the whole patch.
   Press Ctrl+F5 once after uploading (footer should read v1.9.34).
   config/config.php and config/mail.php are not in the zips.

TESTED (local copy, PHP 8 + MariaDB + Chrome)
   - Hide: menu 250px -> 72px, "Submissions" tooltip on hover, button reads "Show menu".
   - Reload: menu stays hidden; Show brings back icon + names.
   - Requirements row: Candidate DB / Add Candidate icons; Add Candidate opens its pop-up.
   - Reports: Pipeline icons. Under 900px: top menu bar, no toggle. No JavaScript errors.

NEEHA ATS v1.9.35 - Top header bar: company, profile and sign out
=================================================================
Date: 15-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
A white header bar now runs across the top of every page (it stays visible while scrolling).
   - Left: company logo (same logo as the login page) and company name from
     Settings > Company name, with the app name under it. Click it to go to the Dashboard.
   - Right: your initials, name and role. Click it to open the profile menu:
       name, email, role (all records / your records), company,
       My Profile, Change password, Sign out (red).
     The menu closes on Esc or a click elsewhere; arrow keys move through it.
   - The company / user / Sign out box at the bottom of the left menu is removed
     (moved to the header). "Signed in as ..." on the right of the page title is removed
     too; "View as" stays there for HR Director / managers.
   - Phones: logo + company name left, initials circle right (same menu).
   - If the logo cannot load, only the company name is shown.

FILES CHANGED IN v1.9.35 (4 files)
   includes/header.php       Top header bar + profile menu
   includes/sidebar.php      Menu foot (company / user / Sign out) removed
   assets/css/app.css        Header bar and menu styles
   includes/bootstrap.php    APP_VERSION 1.9.35

THE PATCH ZIP (neehait_ats-v1.9.35-top-header-bar.zip)
   Cumulative since live v1.9.18 (same 23 files as the v1.9.34 patch).
   Live on v1.9.34: upload just the 4 files above.
   Live on v1.9.30-v1.9.33: also upload assets/js/app.js and assets/js/reports.js (from v1.9.34).
   Below v1.9.30: import LIVE-neehaits_ats-update-v1.9.30.sql FIRST, then the whole patch.
   Press Ctrl+F5 once after uploading (footer should read v1.9.35).
   config/config.php and config/mail.php are not in the zips.

TESTED (local copy, PHP 8 + MariaDB + Chrome, desktop 1440px and phone 420px)
   - Header shows company + user; menu opens, closes on Esc and outside click.
   - Change password opens My Profile at the password form; Sign out returns to the login page.
   - Header stays on top while scrolling, with the left menu shown or hidden. No JavaScript errors.

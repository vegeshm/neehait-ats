NEEHA ATS v1.9.53 - Left menu in a "trending" style
===================================================
Date: 17-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
   - Each menu icon sits in a small rounded tile; on mouse over the tile
     turns blue and the item slides slightly.
   - The current page is a bright blue pill with a soft glow and a blue
     accent bar on the left edge.
   - Section headings (OVERVIEW, RECRUITMENT, REPORTING, ADMINISTRATION)
     have a thin fading line after them.
   - Deeper navy background with a soft blue glow; a line under the brand.
   - In text mode, the letter badge next to the menu name now matches the
     header badge: blue outline and blue letter on navy.
   - A small card at the foot of the menu shows the app name and version.
   - The menu now stays in view while the page scrolls (desktop). On short
     screens the menu scrolls on its own.
   - Hidden (icons only) menu: bigger icon tiles, the current page is a blue
     tile, sections are split by thin lines, names still show on mouse over.
   - Tablets and phones: same horizontal bar at the top as before.
   Permissions are unchanged: items and headings a user can't open stay hidden.
   The Logo / Text choice in Settings > Branding still works as in v1.9.52.

FILES CHANGED IN v1.9.53 (3 files)
   includes/sidebar.php
   includes/bootstrap.php      (APP_VERSION 1.9.53)
   assets/css/app.css          (new block at the end, "v1.9.53")

THIS PATCH ZIP ALSO HOLDS THE v1.9.52 FILES (same as the v1.9.52 patch):
   ajax/logo.php, logo.php, assets/js/settings.js, assets/images/*.png,
   includes/auth-layout.php, includes/functions.php, includes/header.php,
   modules/settings/index.php

INSTALL (live, cPanel)
   1. File Manager -> neehait_ats folder -> Upload neehait_ats-v1.9.53-trending-menu.zip
   2. Extract into neehait_ats (overwrite). config/ is not in the zip.
   3. Hard refresh the browser (Ctrl+F5).

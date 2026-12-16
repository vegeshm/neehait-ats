NEEHA ATS v1.9.31 - Requirement ID links from the Candidate Tracker
=====================================================================
Date: 14-12-2026          Database changes: NONE (no SQL to import)

WHAT'S NEW
1. Candidate Tracker (modules/candidates/index.php), Role column:
   the Requirement ID (e.g. NEEHA-REQ-0056) is now a link (blue, underline + light
   background on hover, small arrow showing it opens a new tab).
   It opens modules/requirements/index.php?requirement=NEEHA-REQ-0056 in a NEW TAB
   (target="_blank" rel="noopener noreferrer"). The Candidate Tracker tab keeps its
   search, filters, sorting and page exactly as they were.
   Users who cannot open Requirements (no "Requirements - View" permission) still see
   the ID as plain text.

2. Requirements page (modules/requirements/index.php):
   - ?requirement=ID puts the ID in the search box automatically and shows only the
     requirement whose Requirement ID is EXACTLY that ID (NEEHA-REQ-0056 does not
     also show NEEHA-REQ-00560 or a requirement that only mentions the ID in its text).
   - The matched ID is highlighted in yellow like any search.
   - "Clear filters", or typing a new search, removes the link filter (and the
     ?requirement= part of the address) and shows all requirements again.
   - No ?requirement= in the address: the list loads exactly as before.
   - Recruiters still only see their own requirements: a requirement outside their
     view shows "No requirements match the current search or filters."

SECURITY / VALIDATION
   - The ID must be letters, digits and - _ . / only, max 50 characters (checked in
     the browser AND on the server). Anything else is ignored in the browser and
     matches nothing on the server. The value is always sent as a bound parameter
     (prepared statement), and escaped when shown.

FILES CHANGED IN v1.9.31 (5 files)
   assets/js/app.js          ATS.reqLink(), Role column link, ?requirement= handling
   assets/css/app.css        a.req-link style (end of file)
   includes/crud.php         exact "requirement" filter + validation; reqLink flag for the tracker page
   includes/modules.php      requirements filter 'requirement' => r.req_code
   includes/bootstrap.php    APP_VERSION 1.9.31

THE PATCH ZIP (neehait_ats-v1.9.31-requirement-id-links.zip)
   Cumulative since live v1.9.18, the same 20 files as the v1.9.30 patch with the 5
   files above updated. If the live site is already on v1.9.30 you only need the 5
   files above; uploading the whole patch is also safe.
   If the live database does not have migrations 018-020 yet, import
   LIVE-neehaits_ats-update-v1.9.30.sql FIRST (unchanged; v1.9.31 adds no SQL).

INSTALL (live, cPanel)
   1. Back up the neehait_ats folder.
   2. File Manager -> neehait_ats -> Upload the patch zip -> Extract (overwrite).
      config/config.php and config/mail.php are not in the zip and are not touched.
   3. Press Ctrl+F5 once (the version number refreshes the cached JS/CSS).

TESTED (local copy, PHP 8 + MariaDB + Chrome)
   - Tracker shows 8 linked IDs, each with target=_blank and rel="noopener noreferrer".
   - Clicking NEEHA-REQ-0056 opened a new tab; search box = NEEHA-REQ-0056;
     "Showing 1-1 of 1 (filtered from 61)"; decoy NEEHA-REQ-00561 and a requirement
     mentioning NEEHA-REQ-0056 in its skills were not shown.
   - Tracker tab URL and filters unchanged.
   - Clear filters -> all 61; typing a new search -> normal search, link filter gone.
   - Invalid value (x' OR 1=1 --<script>) -> ignored, all requirements shown.
   - Unknown ID (NEEHA-REQ-9999) -> "No requirements match ..." with Clear filters.
   - No JavaScript errors.

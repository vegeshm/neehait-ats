NEEHA ATS v1.9.23 - Search matches highlighted in yellow (9 Dec 2026)
====================================================================

What changed
- When you search, every matching word in the results gets a yellow background.
  Example: type "Java" and each "Java" (also inside "JavaScript", any letter case)
  is marked yellow in the list.
- Works on: Client Requirements, Candidate Tracker, Candidate Database, Submissions,
  Placements, Clients, Users, Activity Logs and Email Log.
- Uses the toolbar search box and the text boxes under the column headers
  (Requirement, Client, End client, Payroll, Location, Certification, Candidate,
  Designation / skills, etc.). The Candidate Database keyword and location boxes too.
- Several words ("Java Spring") highlight each word; "quoted phrases" highlight as a
  whole. Joining words (and, or, with ...) and experience numbers (5, 5+, 3yrs) are not
  highlighted, so phone numbers and dates do not light up.
- Only the visible text changes: links, badges (role / recruiter), action icons,
  buttons and tooltips keep working exactly as before. Clearing the search removes
  the highlight.

DATABASE: no SQL in this release.

LIVE (neehaitservices.com) - live is on v1.9.18, so this patch also carries every
v1.9.19 - v1.9.22 file:
  1. If not done yet: phpMyAdmin -> neehaits_ats -> Import -> LIVE-neehaits_ats-update-v1.9.22.sql
     (migration 018 for Shift). Import the SQL BEFORE uploading the code.
  2. File Manager -> neehait_ats -> upload neehait_ats-v1.9.23-search-highlight.zip -> Extract (overwrite).
  3. Hard-refresh the browser (Ctrl+F5). The footer should read v1.9.23.

LOCAL (XAMPP): files already written to C:\xampp\htdocs\neehait_ats. No SQL needed
(018 from v1.9.22 must already be imported). Press Ctrl+F5 once.

Files changed in v1.9.23
  assets/js/app.js              (ATS.searchTerms + ATS.highlight, used by every list)
  assets/js/datatables-grid.js  (highlight after each draw, column text filters)
  assets/css/app.css            (mark.search-hl yellow style)
  includes/bootstrap.php        (APP_VERSION 1.9.23)
Patch zip neehait_ats-v1.9.23-search-highlight.zip = the 16 files of v1.9.22 with these
updated. Unsure of the live version? Use neehait_ats-v1.9.23-FULL.zip (no config,
uploads or logs, so config/config.php and config/mail.php are not touched).

Quick check
1. Requirements: type "Java" in the search box -> every "Java" in the rows is yellow.
2. Type a client name in the Client column box -> that name is yellow.
3. Candidate Database: keyword "Java, Spring" -> both words yellow in Designation / skills.
4. Clear filters -> highlight gone.

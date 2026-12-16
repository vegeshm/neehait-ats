Neeha IT ATS v1.9.12 - Inline status change and newest requirements first
=========================================================================

WHAT CHANGED
1. Inline status (Client Requirements list)
   - The Status column is now a coloured drop-down (Active / On Hold / Filled / Closed).
     Pick a new status and it is saved at once by AJAX: no page reload, no Edit form.
   - A green notification confirms the change ("NEEHA-REQ-0003 status changed to Filled.").
     On an error a red notification is shown and the drop-down goes back to the old status.
   - The drop-down is locked while it saves, so a double change cannot be sent.
   - Every change is written to Activity Logs (module requirements, action status,
     e.g. "NEEHA-REQ-0003 Java Developer: On Hold -> Filled").
   - Same drop-down in the "Active requirements" table on the Dashboard.
   - Works in the phone / tablet card layout too.

2. Newest first
   - The Requirements list now opens sorted by Created date, newest at the top
     (created_at DESC, then ID DESC for records created at the same time).
   - The "Created" column header shows the sort arrow; clicking any header still sorts.
   - On phones the sort box starts on "Sort: Newest first".

PERMISSIONS (unchanged rules)
- Drop-down shown only to users whose role has Requirements -> Edit.
  Others still see the read-only status tag.
- The server checks again: Requirements Edit permission (403 otherwise) and the
  recruiter scope (a recruiter can only change requirements assigned to them; 404 otherwise).
- Only the four valid statuses are accepted (422 otherwise).
- Like the bulk "Change status" action, an inline change does NOT email the assigned
  recruiters. Changing the status in the Edit form still sends the "updated" email as before.

KEPT WORKING
- Search box, column filters (incl. Status filter), Clear filters, paging, rows per page,
  sorting, bulk actions, Export CSV, Import CSV, row icons (view / edit / delete).

DATABASE
- No SQL.

FILES CHANGED (7)
  includes/bootstrap.php        (version 1.9.12)
  includes/modules.php          (default sort: created, desc)
  includes/crud.php             (page config: defaultSort, statuses)
  ajax/crud.php                 (action=status now also for requirements)
  assets/js/app.js              (status drop-down + AJAX save + notification)
  assets/js/datatables-grid.js  (default sort arrow)
  assets/css/app.css            (drop-down style)

INSTALL - LIVE (neehaitservices.com/neehait_ats)
1. Live must already have v1.9.11. If unsure, use neehait_ats-v1.9.12-FULL.zip instead
   (it has no config/config.php or config/mail.php, so your settings stay).
2. Back up public_html/neehait_ats, upload neehait_ats-v1.9.12-inline-status.zip there with
   cPanel File Manager and Extract (overwrite).
3. Press Ctrl+F5 on the Requirements page. The footer should show v1.9.12.

LOCAL XAMPP
- The 7 files are already copied into C:\xampp\htdocs\neehait_ats. Press Ctrl+F5.

TESTED (PHP 8.3 + MariaDB 10.11, Chromium)
- Admin: list opens newest first, inline change On Hold -> Filled saved, toast shown,
  colour updated, activity logged; Status filter, search, header sort still work.
- Invalid status -> 422 with message. Recruiter with Edit: sees only own requirements,
  changing another recruiter's requirement -> 404. Role without Edit: no drop-down, POST -> 403.
- Phone width 390px: card layout with the drop-down, sort box "Newest first". No JS errors.

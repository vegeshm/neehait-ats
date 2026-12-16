Neeha ATS v1.9.38 - Delete / Bulk delete on Email Log and Activity Logs (NO SQL)

What's new (Administrator role only):
  - Email Log (modules/email-log) and Activity Logs (modules/activity) now have
    a tick box on every row and a red bin icon (Delete) at the end of each row.
  - Ticking one or more rows (or the tick box in the header for the whole page)
    shows a bar with "Delete selected" and "Clear selection".
  - Every delete asks for confirmation first and cannot be undone.
  - Each deletion is written to the Activity Log ("Deleted N email log entries",
    "Deleted N activity log entries"), so there is always a record of who removed
    entries, even after activity entries are deleted.
  - Managers, recruiters and other roles do not see the tick boxes, icons or bar.
    The server also checks the role: a non-administrator delete request is refused
    (403) and logged as "denied".
  - At most 1000 entries per delete.

Changed files (upload into public_html/neehait_ats, overwrite):
  includes/bootstrap.php        (version 1.9.38, refreshes browser JS cache)
  includes/functions.php        (log_delete_ids helper)
  ajax/email-log.php            (POST action=delete, admin only)
  ajax/activity.php             (POST action=delete, admin only)
  modules/email-log/index.php   (canDelete flag)
  modules/activity/index.php    (canDelete flag)
  assets/js/app.js              (ATS.logDelete shared helper)
  assets/js/email-log.js
  assets/js/activity.js

No database change. config/config.php and config/mail.php are not included.

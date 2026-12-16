# Neeha IT ATS (PHP 8 + MySQL)

The Neeha ATS HTML prototype (`Neeha_ATS_Updated.html`) converted into a database-driven, multi-user web app.
The look is the prototype's own: navy sidebar, the client-submission-rule notice, metric cards, panels,
tables, pills and dialogs. Everything that lived in browser localStorage now lives in MySQL.

## 1. Install on XAMPP (Windows)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Put this folder at `C:\xampp\htdocs\neehait_ats` (so `index.php` is at `C:\xampp\htdocs\neehait_ats\index.php`).
3. Check `config\config.php`. XAMPP defaults are already filled in (`localhost`, database `neehait_ats`, user `root`, empty password).
   If your MySQL root has a password, put it in `DB_PASS`.
4. Open **http://localhost/neehait_ats/**. You are sent to the one-time setup page:
   - **Step 1** creates the `neehait_ats` database if it does not exist.
   - **Step 2** creates the tables (button "Install database tables").
   - **Step 3** creates the first **Super Admin** with a password you choose, then signs you in.
   After that, `setup.php` locks itself. There is no default password anywhere in the code.

**Prefer phpMyAdmin?** Select the `neehait_ats` database → Import → `database/migrations/001_core_schema.sql`,
then `002_seed_data.sql`. Then open http://localhost/neehait_ats/ and only Step 3 remains.

### Safe with an existing database
The migrations only use `CREATE TABLE IF NOT EXISTS` and `INSERT IGNORE`. They never drop, alter or empty
a table, so running them on an existing `neehait_ats` database keeps all existing tables and rows, and running
them twice changes nothing. Setup lists any other tables it finds and leaves them untouched.
If your existing database already has tables named `users`, `roles`, `clients`, `requirements`, `candidates`
or `submissions` with different columns, do not import; send the phpMyAdmin export first so they can be merged.

### Backups
Before upgrading later: phpMyAdmin → `neehait_ats` → Export → Quick → SQL, and copy the
`neehait_ats` folder (especially `uploads\resumes`).

## 2. Roles and permissions

| Role | Default access |
|---|---|
| **Super Admin / Administrator** | Everything, always. Cannot be limited, so one account can always manage the system. |
| **Manager** (the prototype's "HR Director") | Dashboard; Requirements view/add/edit/export/import/approve; Candidates view/add/edit/export/import; Submissions view/add/edit/export; Clients view/add/edit/export; **all recruiters' records** |
| **Staff / Recruiter** (prototype's Recruiter 1–3) | Dashboard; Requirements view; Candidates view/add/edit; Submissions view/add/edit; Clients view. Sees **only records assigned to them**. |

- **Roles & Permissions** page: tick View / Add / Edit / Delete / Export / Import / Approve per module for each role, create extra roles.
- **Users → Permissions**: per-user extra or fewer permissions on top of the role (outlined boxes differ from the role).
- **All recruiters' records** = the HR Director view. Without it, a user only sees requirements, candidates and submissions whose recruiter is them.
- **Approve on Requirements** = may tick "Direct submission to the end client is separately authorised" on a requirement.
- Every page **and** every AJAX endpoint checks permissions on the server; hidden buttons are only a convenience.

## 3. What each prototype feature became

| Prototype | Now |
|---|---|
| "View as" HR Director / Recruiter 1–3 dropdown (preview only) | Real sign-in. Users with the all-records permission keep a **View as** dropdown that filters every page to one recruiter. |
| Dashboard 4 cards, Priority Requirements, Recent Submissions | Live counts from MySQL, same tables, plus a submission pipeline chart, submissions-per-month chart, follow-ups due and recent activity. |
| Requirements tab (add, search, assign recruiter, view, export) | Full CRUD, search, status/client/recruiter filters, sorting, pagination, inline recruiter assignment, detail view, CSV export & import. Codes stay `NEEHA-REQ-0001…`. |
| Candidates tab | Full CRUD plus email/phone/CTC/status, **resume upload** (PDF/DOC/DOCX), candidate history (all submissions and status changes), duplicate-email check. |
| Submissions tab with inline status | Full CRUD, inline status change with history, follow-up dates, duplicate check. |
| Unity Minds / Symbiosis / Softbyte rule (alert in the browser) | Enforced on the server: a profile always goes to the requirement's direct client (Unity Minds). Sending to the end client (Symbiosis) is refused unless that requirement is marked "authorised" by someone with Approve. |
| Clients tab (hard-coded route text) | Client directory CRUD (Direct Client / End Client / Payroll Company / Vendor); the route panel and recruiter message are generated from the requirements. Clients in use cannot be deleted. |
| Rule notice text | Editable in **Settings** (`**bold**` supported). |

New: Users, Roles & Permissions, Activity Logs, Settings, My Profile.
**Not added** (not in the prototype; can be added as separate modules if wanted): interview scheduling with interviewers/feedback, and a separate reports page. Interview tracking currently uses the submission status "Interview" and the dashboard counts it.

## 4. Security

- Passwords: `password_hash()` / `password_verify()`, rehash on login; minimum 8 characters with a letter and a number.
- Sessions: strict mode, HttpOnly + SameSite=Lax cookies (Secure automatically on HTTPS), ID regenerated at sign-in, idle timeout (Settings, default 30 min), account re-checked on every request so deactivated users are signed out at once.
- Remember me: random selector + SHA-256-hashed validator, single use (rotated on every use), revoked on password change, deactivation and sign-out; replaying an old cookie fails.
- Brute force: 5 failures per username (or 20 per IP) in 15 minutes locks sign-in (both configurable); every attempt is in login history.
- Password reset: 64-hex random token stored only as a hash, expires (60 min default), single use, older links invalidated, same response whether the account exists or not, throttled per IP.
- CSRF token on every POST (forms and AJAX). Sign-out is a POST.
- All SQL uses PDO prepared statements; column names come from whitelists.
- Output escaped everywhere (`e()` in PHP, `esc()` in JS). CSV exports neutralise spreadsheet formulas.
- Uploads: extension + real MIME check, size limit, random file names, stored in `uploads/resumes` which Apache refuses to serve (`.htaccess`); downloads go through `ajax/resume.php` with permission and ownership checks.
- `config/`, `includes/`, `database/`, `logs/`, `uploads/` are blocked from the web; PHP errors are logged to `logs/php-error.log`, never shown (set `APP_DEBUG` to true only while developing).
- Audit log of every add/edit/delete/status change/assignment/import/export/download/sign-in/denied access.
- Deletes of ATS records are soft deletes (`deleted_at`), with dependency checks.

## 5. Email
XAMPP has no mail server, so **Settings → Mail mode** defaults to "write to `logs/mail.log`". Reset links can
also be created by an admin from **Users → Reset password**, which shows the link to copy. Switch to
"Send with PHP mail()" after configuring SMTP in `php.ini` / `sendmail.ini`.

## 6. Files

```
index.php            → redirects to dashboard or login
login.php, logout.php, forgot-password.php, reset-password.php, setup.php
dashboard.php
config/config.php    → DB credentials, debug flag, timezone        config/database.php → PDO
includes/bootstrap.php (loaded by every page), auth.php, permissions.php, functions.php,
         modules.php (field definitions of the 4 ATS modules), crud.php (list/save/delete/import/export engine),
         header.php, sidebar.php, footer.php, auth-layout.php
modules/requirements|candidates|submissions|clients|users|roles|activity|settings|profile/index.php
ajax/crud.php (ATS modules), dashboard.php, users.php, roles.php, activity.php, settings.php, profile.php, scope.php, resume.php
assets/css/app.css   → the prototype's CSS + CMS additions
assets/js/app.js     → AJAX, tables, forms, dialogs, toasts; dashboard.js, users.js, roles.js, activity.js
assets/plugins/      → Bootstrap 5.3.3, jQuery 3.7.1, Chart.js 4.4.4 (local copies, no CDN)
database/migrations/001_core_schema.sql, 002_seed_data.sql
uploads/resumes/     → resume files (not web-accessible)
logs/                → php-error.log, mail.log (not web-accessible)
TEST-RESULTS.md      → test checklist and results
```

## 7. Database tables
`roles`, `users`, `app_modules`, `role_permissions`, `user_permissions`, `login_history`, `auth_tokens`,
`password_resets`, `activity_logs`, `settings`, `clients`, `requirements`, `candidates`, `submissions`,
`submission_history`, `schema_migrations`. Foreign keys keep references valid; deleting a user sets their
records to Unassigned instead of deleting them.

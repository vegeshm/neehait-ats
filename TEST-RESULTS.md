# Test results

Run on 20 Nov 2026 against **Apache 2.4 + PHP 8.3 + MariaDB 10.11** (the same kind of stack XAMPP ships), app served at `/neehait_ats/`, driven by an automated Chromium browser (Playwright). Also passed on PHP's built-in server.

**All 90 checks passed.**

## Setup
| Result | Check |
|---|---|
| PASS | Setup creates the database, installs tables, rejects a weak admin password, creates the admin and signs in |
| PASS | setup.php locks itself after the first admin exists |
| PASS | Running both migrations again on a populated database changes no rows or settings |
| PASS | Apache blocks config/, includes/, database/*.sql, logs/, uploads/resumes/ (403) |

## Authentication, roles, CRUD, AJAX
| Result | Check |
|---|---|
| PASS | admin login -> dashboard |
| PASS | 3 users added (4 rows) |
| PASS | duplicate username rejected |
| PASS | user search |
| PASS | client email validation |
| PASS | client added |
| PASS | requirement form defaults client to Unity Minds |
| PASS | requirement added as NEEHA-REQ-0003 |
| PASS | inline assign recruiter |
| PASS | requirement search |
| PASS | sort by requirement desc |
| PASS | requirement detail shows SUBMIT TO |
| PASS | fake PDF rejected |
| PASS | candidate with resume added |
| PASS | duplicate candidate email rejected |
| PASS | route info shows Unity Minds |
| PASS | direct checkbox disabled (not authorised) |
| PASS | submission recorded to Unity Minds |
| PASS | server blocks direct submission to end client |
| PASS | duplicate submission blocked |
| PASS | inline status change |
| PASS | submission history recorded |
| PASS | approve: authorise direct submission |
| PASS | authorised direct submission goes to Symbiosis |
| PASS | candidate with submissions cannot be deleted |
| PASS | client in use cannot be deleted |
| PASS | POST without CSRF token rejected |
| PASS | CSV export |
| PASS | CSV import (1 ok, 2 rejected) |
| PASS | delete unused client |
| PASS | dashboard counts |
| PASS | view as Ravi filters |
| PASS | activity log has entries |
| PASS | roles matrix shows |
| PASS | custom permission saved |
| PASS | reset link created |
| PASS | logout |
| PASS | dashboard blocked after logout |
| PASS | forced password change redirect |
| PASS | AJAX blocked until password changed |
| PASS | password changed -> dashboard |
| PASS | recruiter sees only own counts |
| PASS | recruiter sidebar has no admin |
| PASS | no View-as for recruiter |
| PASS | recruiter direct URL to Users -> 403 |
| PASS | recruiter AJAX users list -> 403 |
| PASS | recruiter cannot read unassigned REQ-0002 |
| PASS | recruiter cannot delete candidate |
| PASS | recruiter cannot add requirement |
| PASS | recruiter candidate forced to own recruiter id |
| PASS | recruiter cannot use View as |
| PASS | recruiter requirements list = 1, no add button |
| PASS | custom permission lets recruiter2 add requirement |
| PASS | remember cookie set (HttpOnly) |
| PASS | session cookie HttpOnly + SameSite=Lax |
| PASS | remember-me signs back in |
| PASS | remember token rotated |
| PASS | old remember token cannot be replayed |
| PASS | reset password with link |
| PASS | reset link single-use |
| PASS | login with new password |
| PASS | brute-force lockout after 5 failures |
| PASS | deactivate user |
| PASS | cannot deactivate self |
| PASS | inactive user cannot sign in |

## Pages, settings, roles, pagination, layouts, session expiry
| Result | Check |
|---|---|
| PASS | page renders dashboard.php |
| PASS | page renders modules/requirements/index.php |
| PASS | page renders modules/candidates/index.php |
| PASS | page renders modules/submissions/index.php |
| PASS | page renders modules/clients/index.php |
| PASS | page renders modules/users/index.php |
| PASS | page renders modules/roles/index.php |
| PASS | page renders modules/activity/index.php |
| PASS | page renders modules/settings/index.php |
| PASS | page renders modules/profile/index.php |
| PASS | settings server validation (rows min 5) |
| PASS | settings saved |
| PASS | role permissions saved |
| PASS | admin role locked |
| PASS | new role created |
| PASS | custom role deleted |
| PASS | activity CSV export |
| PASS | pagination page 2 |
| PASS | resume download for authorised user |
| PASS | no horizontal page scroll on mobile |
| PASS | idle session expires -> login with message |

## Not tested here
- Real email delivery (XAMPP default is log mode; links were verified from logs/mail.log and the admin reset dialog).
- Your own XAMPP machine: please run the manual smoke test below once after installing.

## Manual smoke test after install (5 minutes)
1. Open http://localhost/neehait_ats/ → setup → create your admin.
2. Users → add a Manager and a Staff user (untick 'ask to change password' for a quick test).
3. Requirements → assign NEEHA-REQ-0001 to the Staff user with the Recruiter dropdown.
4. Candidates → add a candidate with a PDF resume; Submissions → record a submission (it must say SUBMIT TO: Unity Minds).
5. Sign out, sign in as the Staff user: only REQ-0001 is visible, there is no Administration menu, and http://localhost/neehait_ats/modules/users/index.php shows Access denied.

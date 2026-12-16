-- =====================================================================
-- Neeha IT ATS  ·  Migration 002  ·  Roles, modules, permissions,
-- settings and the starting records from the HTML prototype.
-- Safe to run more than once: rows are only inserted, never changed,
-- and the one-time defaults are skipped once this migration is recorded,
-- so permissions or records you later edit or delete are not restored.
-- No user account is created here: open setup.php to create the first
-- administrator (it locks itself afterwards).
-- =====================================================================
SET NAMES utf8mb4;

-- Modules (new ones can always be added; INSERT IGNORE keeps existing rows)
INSERT IGNORE INTO app_modules (module_key, name, section, actions, description, sort_order) VALUES
('dashboard',     'Dashboard',              'Recruitment',    'view',                                     'Dashboard cards, pipeline chart, priority requirements and recent submissions', 10),
('requirements',  'Requirements',           'Recruitment',    'view,add,edit,delete,export,import,approve','Client requirements. Approve = authorise direct submission to the end client', 20),
('candidates',    'Candidates',             'Recruitment',    'view,add,edit,delete,export,import',       'Candidate tracker, resumes and history', 30),
('submissions',   'Submissions',            'Recruitment',    'view,add,edit,delete,export',              'Profiles submitted to direct clients', 40),
('clients',       'Clients',                'Recruitment',    'view,add,edit,delete,export,import',       'Client directory and submission route', 50),
('all_records',   'All recruiters\' records','Recruitment',   'view',                                     'HR Director view: see every recruiter\'s records, not only your own', 60),
('users',         'Users',                  'Administration', 'view,add,edit,delete',                     'User accounts, roles, custom permissions and login history', 70),
('roles',         'Roles & Permissions',    'Administration', 'view,edit',                                'Role permission matrix', 80),
('activity_logs', 'Activity Logs',          'Administration', 'view,export',                              'Audit trail of every change', 90),
('settings',      'Settings',               'Administration', 'view,edit',                                'Application settings', 100);

-- The three roles
INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES
('admin',   'Super Admin / Administrator', 'Full access to every module, user and setting', 1),
('manager', 'Manager',                     'HR Director style access to all records; configurable', 1),
('staff',   'Staff / Recruiter',           'Works on the records assigned to them; configurable', 1);

-- Default role permissions (only on the first run)
INSERT IGNORE INTO role_permissions (role_id, module_key, action)
SELECT r.id, p.module_key, p.action
FROM roles r
JOIN (
  SELECT 'admin' AS role_slug, 'dashboard' AS module_key, 'view' AS action
  UNION ALL SELECT 'admin','requirements','view'   UNION ALL SELECT 'admin','requirements','add'
  UNION ALL SELECT 'admin','requirements','edit'   UNION ALL SELECT 'admin','requirements','delete'
  UNION ALL SELECT 'admin','requirements','export' UNION ALL SELECT 'admin','requirements','import'
  UNION ALL SELECT 'admin','requirements','approve'
  UNION ALL SELECT 'admin','candidates','view'     UNION ALL SELECT 'admin','candidates','add'
  UNION ALL SELECT 'admin','candidates','edit'     UNION ALL SELECT 'admin','candidates','delete'
  UNION ALL SELECT 'admin','candidates','export'   UNION ALL SELECT 'admin','candidates','import'
  UNION ALL SELECT 'admin','submissions','view'    UNION ALL SELECT 'admin','submissions','add'
  UNION ALL SELECT 'admin','submissions','edit'    UNION ALL SELECT 'admin','submissions','delete'
  UNION ALL SELECT 'admin','submissions','export'
  UNION ALL SELECT 'admin','clients','view'        UNION ALL SELECT 'admin','clients','add'
  UNION ALL SELECT 'admin','clients','edit'        UNION ALL SELECT 'admin','clients','delete'
  UNION ALL SELECT 'admin','clients','export'      UNION ALL SELECT 'admin','clients','import'
  UNION ALL SELECT 'admin','all_records','view'
  UNION ALL SELECT 'admin','users','view'          UNION ALL SELECT 'admin','users','add'
  UNION ALL SELECT 'admin','users','edit'          UNION ALL SELECT 'admin','users','delete'
  UNION ALL SELECT 'admin','roles','view'          UNION ALL SELECT 'admin','roles','edit'
  UNION ALL SELECT 'admin','activity_logs','view'  UNION ALL SELECT 'admin','activity_logs','export'
  UNION ALL SELECT 'admin','settings','view'       UNION ALL SELECT 'admin','settings','edit'
  -- Manager
  UNION ALL SELECT 'manager','dashboard','view'
  UNION ALL SELECT 'manager','requirements','view'   UNION ALL SELECT 'manager','requirements','add'
  UNION ALL SELECT 'manager','requirements','edit'   UNION ALL SELECT 'manager','requirements','export'
  UNION ALL SELECT 'manager','requirements','import' UNION ALL SELECT 'manager','requirements','approve'
  UNION ALL SELECT 'manager','candidates','view'     UNION ALL SELECT 'manager','candidates','add'
  UNION ALL SELECT 'manager','candidates','edit'     UNION ALL SELECT 'manager','candidates','export'
  UNION ALL SELECT 'manager','candidates','import'
  UNION ALL SELECT 'manager','submissions','view'    UNION ALL SELECT 'manager','submissions','add'
  UNION ALL SELECT 'manager','submissions','edit'    UNION ALL SELECT 'manager','submissions','export'
  UNION ALL SELECT 'manager','clients','view'        UNION ALL SELECT 'manager','clients','add'
  UNION ALL SELECT 'manager','clients','edit'        UNION ALL SELECT 'manager','clients','export'
  UNION ALL SELECT 'manager','all_records','view'
  -- Staff / Recruiter
  UNION ALL SELECT 'staff','dashboard','view'
  UNION ALL SELECT 'staff','requirements','view'
  UNION ALL SELECT 'staff','candidates','view'       UNION ALL SELECT 'staff','candidates','add'
  UNION ALL SELECT 'staff','candidates','edit'
  UNION ALL SELECT 'staff','submissions','view'      UNION ALL SELECT 'staff','submissions','add'
  UNION ALL SELECT 'staff','submissions','edit'
  UNION ALL SELECT 'staff','clients','view'
) p ON p.role_slug = r.slug
WHERE NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '002_seed_data');

-- Settings (INSERT IGNORE: values you change in Settings are kept)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('app_name',                'NEEHA ATS'),
('company_name',            'Neeha IT Services'),
('tagline',                 'Recruitment Operations Workspace'),
('page_subtitle',           'Track client requirements, recruiters and submissions'),
('submission_rule',         '**Client submission rule:** Neeha IT submits profiles to **Unity Minds**. **Symbiosis** is the end client and may be disclosed to candidates. **Softbyte** is the payroll company. Never send profiles directly to Symbiosis unless separately authorized.'),
('recruiter_message',       'We are recruiting for an opportunity at {end_client} through our client {client}. Employment payroll is with {payroll}. Profiles are submitted to {client} for evaluation.'),
('rows_per_page',           '10'),
('session_timeout_minutes', '30'),
('remember_me_days',        '30'),
('login_max_attempts',      '5'),
('login_lockout_minutes',   '15'),
('reset_token_minutes',     '60'),
('resume_max_mb',           '5'),
('mail_mode',               'log'),
('mail_from',               'no-reply@neehait.local');

-- Clients from the prototype (Unity Minds -> Symbiosis, payroll Softbyte)
INSERT IGNORE INTO clients (name, type, location, notes, status)
SELECT * FROM (
  SELECT 'Unity Minds' AS name, 'Direct Client' AS type, 'Pune' AS location,
         'Neeha IT sends all Symbiosis candidate profiles to Unity Minds. End client: Symbiosis. Payroll: Softbyte.' AS notes, 'Active' AS status
  UNION ALL SELECT 'Symbiosis', 'End Client', 'Pune', 'End client. May be disclosed to candidates when they ask. Never send profiles directly unless separately authorized.', 'Active'
  UNION ALL SELECT 'Softbyte', 'Payroll Company', NULL, 'Payroll company for Symbiosis placements.', 'Active'
) s
WHERE NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '002_seed_data');

-- Requirements from the prototype
INSERT IGNORE INTO requirements (req_code, title, client_id, end_client_id, payroll_client_id, industry, experience, location,
  work_mode, budget, joining, interview_process, certification, skills, openings, status, notes)
SELECT s.req_code, s.title, cu.id, ce.id, cp.id, s.industry, s.experience, s.location, s.work_mode, s.budget, s.joining,
       s.interview_process, s.certification, s.skills, s.openings, 'Active', s.notes
FROM (
  SELECT 'NEEHA-REQ-0001' AS req_code, 'Palo Alto Networks Firewall AMC Engineer' AS title,
         'Education / Educational Institutions' AS industry, '4+ years overall; 3+ years production Palo Alto / Panorama' AS experience,
         'Pune' AS location, 'Work from Office' AS work_mode, 'Up to 30% hike on last drawn CTC' AS budget, 'Immediate' AS joining,
         'Profile selection → Interview rounds' AS interview_process, 'Current PCNSE (mandatory)' AS certification,
         'Palo Alto Firewalls, Panorama, PAN-OS, NAT, VPN, GlobalProtect, HA, routing, patching, monitoring, TAC coordination' AS skills,
         'Not confirmed' AS openings,
         'Submit candidate profiles to Unity Minds ONLY. Symbiosis is the end client; inform candidate if asked. Commercial terms to be reconfirmed.' AS notes
  UNION ALL SELECT 'NEEHA-REQ-0002', 'VMware Infrastructure AMC Engineer',
         'Education / Educational Institutions', '4+ years overall; 3+ years production vSphere',
         'Pune', 'Work from Office', 'Up to 30% hike on last drawn CTC', 'Immediate',
         'Profile selection → Interview rounds', 'Current VCP-DCV (mandatory)',
         'VMware vSphere, ESXi, vCenter, HA, DRS, vMotion, virtual networking, datastores, backup, DR, patching, performance monitoring, Broadcom TAC',
         'Not confirmed',
         'Submit candidate profiles to Unity Minds ONLY. Symbiosis is the end client; inform candidate if asked. Commercial terms assumed shared with Position 1; confirm.'
) s
JOIN clients cu ON cu.name = 'Unity Minds'
LEFT JOIN clients ce ON ce.name = 'Symbiosis'
LEFT JOIN clients cp ON cp.name = 'Softbyte'
WHERE NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration = '002_seed_data');

INSERT IGNORE INTO schema_migrations (migration) VALUES ('002_seed_data');

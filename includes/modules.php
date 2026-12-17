<?php
/**
 * Definitions of the four ATS modules that came from the HTML dashboard
 * (Requirements, Candidates, Submissions, Clients). The generic engine in
 * includes/crud.php and ajax/crud.php use these for listing, searching,
 * sorting, filtering, validation, export and import.
 */
defined('APP_ROOT') or exit;

const REQUIREMENT_STATUSES = ['Active', 'On Hold', 'Filled', 'Closed'];
const CANDIDATE_STATUSES   = ['New', 'Screening', 'Shortlisted', 'Submitted', 'Interview', 'Placed', 'Rejected', 'On Hold'];
const SUBMISSION_STATUSES  = ['Submitted', 'Client Review', 'Shortlisted', 'Interview', 'Selected', 'Rejected', 'On Hold', 'Joined'];
const CLIENT_TYPES         = ['Direct Client', 'End Client', 'Payroll Company', 'Vendor', 'Other'];
const CLIENT_STATUSES      = ['Active', 'Inactive'];
const WORK_MODES           = ['Work from Office', 'Hybrid', 'Remote'];
const EMPLOYMENT_TYPES     = ['Full-time', 'Contract', 'Contract-to-Hire', 'Part-time', 'Freelance'];
const PLACEMENT_STATUSES   = ['Active', 'Completed', 'Backed out', 'Terminated'];
const SAMPLE_RESUMES_MAX   = 20; // v1.9.58: the most sample resumes one requirement can hold
const PLACEMENT_RATE_TYPES = ['Monthly', 'Hourly', 'Daily', 'Annual', 'One-time fee'];
const CURRENCIES           = ['INR', 'USD', 'EUR', 'GBP', 'AED', 'SGD', 'AUD', 'CAD'];
const JD_SOURCES           = ['text', 'file']; // v1.9.6: Enter / paste JD, or Upload Client JD file
const SHIFTS               = ['Day Shift', 'Night Shift', 'Rotational Shift', 'General Shift']; // v1.9.22: requirements.shift (optional)

function entities(): array
{
    return [
        'requirements' => [
            'table'       => 'requirements',
            'alias'       => 'r',
            'singular'    => 'requirement',
            'code_col'    => 'req_code',
            'code_format' => 'NEEHA-REQ-%04d',
            'title_col'   => 'title',
            'owner_col'   => 'recruiter_id',
            // A requirement belongs to every recruiter in requirement_recruiters (plus the primary recruiter_id)
            'owner_sql'   => '(r.recruiter_id = ? OR EXISTS (SELECT 1 FROM requirement_recruiters rr WHERE rr.requirement_id = r.id AND rr.user_id = ?))',
            'filter_sql'  => ['recruiter_id' => '(r.recruiter_id = ? OR EXISTS (SELECT 1 FROM requirement_recruiters rr WHERE rr.requirement_id = r.id AND rr.user_id = ?))',
                              'recruiter_id:none' => '(r.recruiter_id IS NULL AND NOT EXISTS (SELECT 1 FROM requirement_recruiters rr WHERE rr.requirement_id = r.id))'],
            'select'      => 'r.*, c.name AS client_name,
                              COALESCE(NULLIF(r.end_client, \'\'), ec.name) AS end_client_name,
                              COALESCE(NULLIF(r.payroll_company, \'\'), pc.name) AS payroll_name,
                              u.full_name AS recruiter_name, u.email AS recruiter_email, u.status AS recruiter_status, cu.full_name AS created_by_name,
                              (SELECT COUNT(*) FROM submissions s WHERE s.requirement_id = r.id AND s.deleted_at IS NULL) AS submission_count,
                              (SELECT GROUP_CONCAT(CONCAT_WS(\'|\', ru.id, ru.status, ru.email, ru.full_name) ORDER BY ru.full_name SEPARATOR \';;\')
                                 FROM requirement_recruiters rr JOIN users ru ON ru.id = rr.user_id WHERE rr.requirement_id = r.id) AS recruiters_raw,
                              (SELECT el.status FROM email_logs el WHERE el.module = \'requirements\' AND el.record_id = r.id ORDER BY el.id DESC LIMIT 1) AS last_email_status,
                              CASE WHEN r.updated_at > r.created_at + INTERVAL 2 SECOND THEN r.updated_at END AS last_updated_at',
            'from'        => 'requirements r
                              JOIN clients c ON c.id = r.client_id
                              LEFT JOIN clients ec ON ec.id = r.end_client_id
                              LEFT JOIN clients pc ON pc.id = r.payroll_client_id
                              LEFT JOIN users u ON u.id = r.recruiter_id
                              LEFT JOIN users cu ON cu.id = r.created_by',
            'search'      => ['r.req_code', 'r.title', 'c.name', 'r.end_client', 'r.payroll_company', 'u.full_name', 'r.skills', 'r.preferred_skills', 'r.location', 'r.certification', 'r.industry'],
            'sort'        => ['code' => 'r.id', 'title' => 'r.title', 'client' => 'c.name', 'end_client' => 'r.end_client', 'payroll' => 'r.payroll_company', 'location' => 'r.location',
                              'certification' => 'r.certification', 'recruiter' => 'u.full_name', 'status' => 'r.status', 'created' => 'r.created_at',
                              // v1.9.30: "Updated" column = latest activity (last edit, or created when never edited)
                              'updated' => 'COALESCE(r.updated_at, r.created_at)'],
            'default_sort'=> ['updated', 'desc'], // v1.9.30: latest activity first: COALESCE(updated_at, created_at) DESC, id DESC
            'filters'     => ['status' => 'r.status', 'client_id' => 'r.client_id', 'recruiter_id' => 'r.recruiter_id',
                              // v1.9.31: ?requirement=NEEHA-REQ-0056 (link from the Candidate Tracker) = exact Requirement ID match
                              'requirement' => 'r.req_code'],
            // v1.9.9: DataTables column search (text boxes under the headers). Each key is a request parameter;
            // a list = any of these columns contains the text, a string = SQL with ? placeholders for the text.
            'col_search'  => ['f_requirement'   => ['r.req_code', 'r.title'],
                              'f_client'        => ['c.name'], // v1.9.10: Submit To typed search
                              'f_end_client'    => ['r.end_client', 'ec.name'],
                              'f_payroll'       => ['r.payroll_company', 'pc.name'],
                              'f_location'      => ['r.location', 'r.work_mode'],
                              'f_certification' => ['r.certification'],
                              'f_recruiter'     => '(u.full_name LIKE ? OR EXISTS (SELECT 1 FROM requirement_recruiters rr2 JOIN users ru2 ON ru2.id = rr2.user_id WHERE rr2.requirement_id = r.id AND ru2.full_name LIKE ?))'],
            'date_filters'=> ['created' => 'r.created_at', 'updated' => '(CASE WHEN r.updated_at > r.created_at + INTERVAL 2 SECOND THEN r.updated_at END)'], // created_/updated_from, _to (YYYY-MM-DD); updated = edited only / created_to (YYYY-MM-DD)
            'fields'      => [
                // v1.6.6 form layout: 'col' => half (50%) | quarter (25%); 'wide' = full row. The order below is the order on the form.
                'title'             => ['label' => 'Job Title', 'type' => 'text', 'required' => true, 'max' => 200, 'wide' => true],
                // Row 1
                // v1.9.13: the client's own requirement / job ID (optional, free text; migration 017). Our NEEHA-REQ code stays the system ID.
                'client_req_id'     => ['label' => 'Requirement ID', 'type' => 'text', 'max' => 100, 'col' => 'quarter', 'needs' => 'reqid', 'placeholder' => "Client's ID (optional)"],
                'client_id'         => ['label' => 'Direct Client / Submit To', 'type' => 'client', 'required' => true, 'client_type' => 'Direct Client', 'col' => 'quarter'],
                'budget'            => ['label' => 'Budget / Commercial Terms', 'type' => 'text', 'max' => 200, 'col' => 'half', 'placeholder' => 'Internal only, not shown in the job post'],
                // Row 2 (the existing `skills` column holds the Mandatory Skills)
                // v1.9.11: rich text (TinyMCE). Old plain-text values still show as before; 'max' counts the saved HTML.
                'skills'            => ['label' => 'Mandatory Skills', 'type' => 'richtext', 'max' => 100000, 'col' => 'half', 'height' => 220, 'placeholder' => 'e.g. Java, Spring Boot, AWS (a list or comma separated)'],
                'preferred_skills'  => ['label' => 'Preferred Skills', 'type' => 'richtext', 'max' => 100000, 'col' => 'half', 'height' => 220, 'placeholder' => 'Nice-to-have skills'],
                // Row 3
                'experience'        => ['label' => 'Experience', 'type' => 'text', 'max' => 200, 'col' => 'quarter', 'placeholder' => 'e.g. 5-8 years'],
                'location'          => ['label' => 'Location', 'type' => 'text', 'max' => 150, 'col' => 'quarter'],
                'work_mode'         => ['label' => 'Work Mode', 'type' => 'text', 'max' => 60, 'suggest' => WORK_MODES, 'col' => 'quarter'],
                'employment_type'   => ['label' => 'Employment Type', 'type' => 'text', 'max' => 60, 'suggest' => EMPLOYMENT_TYPES, 'col' => 'quarter'],
                // Row 4
                // v1.9.8: JD text and client JD file are both optional and shown together (no radio switch).
                // jd_source is now a hidden flag the server sets to 'file' when a file is attached.
                'jd_source'         => ['label' => 'JD source', 'type' => 'jdsource', 'options' => JD_SOURCES, 'default' => 'text', 'wide' => true, 'needs' => 'jd'],
                'job_description'   => ['label' => 'Job Description / Client JD (optional)', 'type' => 'richtext', 'max' => 500000, 'wide' => true, 'height' => 360,
                                        'placeholder' => 'Enter or paste the complete job description provided by the client (formatting from Word, ChatGPT or email is kept)...'],
                // v1.9.11: new formatted fields (migration 016)
                'responsibilities'  => ['label' => 'Roles and Responsibilities', 'type' => 'richtext', 'max' => 200000, 'wide' => true, 'height' => 260, 'needs' => 'rich'],
                'candidate_requirements' => ['label' => 'Candidate Requirements', 'type' => 'richtext', 'max' => 200000, 'wide' => true, 'height' => 220, 'needs' => 'rich',
                                        'placeholder' => 'Qualifications, certifications, notice period, location or other conditions the candidate must meet'],
                'jd_file'           => ['label' => 'Upload Client JD file (optional: PDF, DOC or DOCX)', 'type' => 'jdfile', 'wide' => true, 'needs' => 'jd'],
                // Other existing fields (unchanged)
                // Free text (any company name). The old end_client_id / payroll_client_id columns are kept and
                // linked automatically when the name matches a Client Directory entry (see requirement_link_clients()).
                'end_client'        => ['label' => 'End Client', 'type' => 'text', 'max' => 150, 'suggest_from' => 'End Client', 'placeholder' => 'Type the end-client company name', 'section' => 'Other details'],
                'payroll_company'   => ['label' => 'Payroll Company', 'type' => 'text', 'max' => 150, 'suggest_from' => 'Payroll Company', 'placeholder' => 'Type the payroll company name'],
                'industry'          => ['label' => 'Industry', 'type' => 'text', 'max' => 150],
                // v1.9.29: back to a one-line text box (v1.9.25 editor reverted at user request) with no length limit
                // (migration 019 made the column MEDIUMTEXT). 'html_legacy': values saved with the v1.9.25 editor are shown/exported as plain text.
                'certification'     => ['label' => 'Mandatory Certification', 'type' => 'text', 'html_legacy' => true],
                'joining'           => ['label' => 'Joining Timeline', 'type' => 'text', 'max' => 100],
                'interview_process' => ['label' => 'Interview Process', 'type' => 'text', 'max' => 200],
                'openings'          => ['label' => 'Openings', 'type' => 'text', 'max' => 50],
                // v1.9.22: optional working shift (migration 018); v1.9.24: free text box (SHIFTS only offered as suggestions)
                'shift'             => ['label' => 'Shift', 'type' => 'text', 'max' => 40, 'suggest' => SHIFTS, 'needs' => 'shift', 'placeholder' => 'e.g. Day Shift, Night Shift'],
                'status'            => ['label' => 'Status', 'type' => 'select', 'options' => REQUIREMENT_STATUSES, 'default' => 'Active', 'required' => true],
                'recruiter_ids'     => ['label' => 'Assigned Recruiters', 'type' => 'users', 'recruiter' => true, 'wide' => true],
                'direct_submit_authorized' => ['label' => 'Direct submission to the end client is separately authorised', 'type' => 'checkbox', 'perm' => 'approve', 'wide' => true],
                'client_instructions' => ['label' => 'Additional Client Instructions', 'type' => 'richtext', 'max' => 200000, 'wide' => true, 'height' => 220, 'needs' => 'rich',
                                        'placeholder' => 'Submission format, documents or process the client asked for. Not shown in the job post'],
                'notes'             => ['label' => 'Internal Recruiter Instructions', 'type' => 'richtext', 'max' => 200000, 'wide' => true, 'height' => 220, 'placeholder' => 'Internal recruiter notes, not shown in the job post'],
                // v1.9.58: any number of sample resumes at the bottom of the form (migration 021, table requirement_sample_resumes).
                // 'virtual': not a requirements column; entity_save() stores the files and rows itself.
                'sample_resumes'    => ['label' => 'Sample Resumes (optional: PDF, DOC or DOCX, several files)', 'type' => 'samplefiles', 'virtual' => true, 'wide' => true, 'needs' => 'samples'],
            ],
        ],

        'candidates' => [
            'table'       => 'candidates',
            'alias'       => 'c',
            'singular'    => 'candidate',
            'code_col'    => 'cand_code',
            'code_format' => 'CAN-%05d',
            'title_col'   => 'full_name',
            'owner_col'   => 'recruiter_id',
            // v1.9.5: the requirement's client details (read-only on the tracker; never typed again)
            'select'      => 'c.*, r.req_code AS requirement_code, r.title AS requirement_title, u.full_name AS recruiter_name, lcu.full_name AS last_contacted_by_name,
                              rcl.name AS client_name, COALESCE(NULLIF(r.end_client, \'\'), rec.name) AS end_client_name, COALESCE(NULLIF(r.payroll_company, \'\'), rpc.name) AS payroll_name,
                              (SELECT COUNT(*) FROM submissions s WHERE s.candidate_id = c.id AND s.deleted_at IS NULL) AS submission_count',
            'from'        => 'candidates c
                              LEFT JOIN requirements r ON r.id = c.requirement_id
                              LEFT JOIN clients rcl ON rcl.id = r.client_id
                              LEFT JOIN clients rec ON rec.id = r.end_client_id
                              LEFT JOIN clients rpc ON rpc.id = r.payroll_client_id
                              LEFT JOIN users u ON u.id = c.recruiter_id
                              LEFT JOIN users lcu ON lcu.id = c.last_contacted_by',
            // v1.9: the search also looks inside the text of the uploaded resume
            'search'      => array_merge(['c.cand_code', 'c.full_name', 'c.email', 'c.phone', 'c.alternate_phone', 'c.skills', 'c.certification', 'r.title', 'r.req_code', 'c.current_location', 'c.preferred_locations', 'c.current_company'],
                                         v19_ready() ? ['(SELECT rt.content FROM resume_texts rt WHERE rt.candidate_id = c.id)'] : []),
            'sort'        => ['name' => 'c.full_name', 'sourced' => 'c.sourced_on', 'requirement' => 'r.req_code', 'experience' => 'c.experience', 'certification' => 'c.certification',
                              'notice' => 'c.notice_period', 'status' => 'c.status', 'recruiter' => 'u.full_name', 'created' => 'c.created_at', 'code' => 'c.id', 'contacted' => 'c.last_contacted_at'],
            'default_sort'=> ['created', 'desc'],
            'filters'     => ['status' => 'c.status', 'requirement_id' => 'c.requirement_id', 'recruiter_id' => 'c.recruiter_id', 'contact' => 'c.last_contacted_at'],
            // v1.9.9: DataTables column search (see requirements above)
            'col_search'  => ['f_candidate'     => ['c.full_name', 'c.cand_code', 'c.email', 'c.phone', 'c.alternate_phone', 'c.current_company'],
                              'f_role'          => ['r.req_code', 'r.title', 'rcl.name'],
                              'f_experience'    => ['c.experience', 'c.relevant_experience'],
                              'f_certification' => ['c.certification'],
                              'f_notice'        => ['c.notice_period'],
                              'f_recruiter'     => ['u.full_name']],
            'date_filters'=> ['created' => 'c.created_at'],
            // v1.7: "Not contacted in N days" (never contacted = counted from the day the candidate was added)
            'filter_sql'  => ['contact' => "(COALESCE(c.last_contacted_at, c.created_at) < (NOW() - INTERVAL ? DAY) AND c.status NOT IN ('Placed','Rejected'))",
                              'contact:none' => 'c.last_contacted_at IS NULL'],
            'fields'      => [
                // v1.9: resume first; choosing it fills in the empty fields below
                'resume'           => ['label' => 'Resume (PDF, DOC or DOCX)', 'type' => 'file', 'wide' => true],
                // v1.9.2: order follows the team's candidate sheet (Date, Name, Contact, Email, Company, Experience, CTC, Notice, Locations, DOB, PAN)
                'sourced_on'       => ['label' => 'Date', 'type' => 'date', 'default' => date('Y-m-d')],
                'full_name'        => ['label' => 'Candidate Name', 'type' => 'text', 'required' => true, 'max' => 150],
                'requirement_id'   => ['label' => 'Requirement', 'type' => 'requirement'],
                'phone'            => ['label' => 'Phone', 'type' => 'text', 'max' => 40],
                'alternate_phone'  => ['label' => 'Secondary Number', 'type' => 'text', 'max' => 40],
                'email'            => ['label' => 'Email', 'type' => 'email', 'max' => 190],
                'current_company'  => ['label' => 'Current Company', 'type' => 'text', 'max' => 200],
                'experience'       => ['label' => 'Experience', 'type' => 'text', 'max' => 150, 'placeholder' => 'Total, e.g. 6 years'],
                'relevant_experience' => ['label' => 'Relevant Experience', 'type' => 'text', 'max' => 60, 'placeholder' => 'e.g. 4 years'],
                'current_ctc'      => ['label' => 'Current CTC', 'type' => 'text', 'max' => 60],
                'expected_ctc'     => ['label' => 'Expected CTC', 'type' => 'text', 'max' => 60],
                'notice_period'    => ['label' => 'Notice Period', 'type' => 'text', 'max' => 100, 'placeholder' => 'e.g. 30 days or Immediate'],
                // v1.9.1: Preferred Location, then Current Location
                'preferred_locations' => ['label' => 'Preferred Location', 'type' => 'text', 'max' => 500, 'placeholder' => 'e.g. Pune, Bengaluru or Anywhere'],
                'current_location' => ['label' => 'Current Location', 'type' => 'text', 'max' => 150],
                // v1.9.2: personal data, shown only to HR Director accounts (others can enter or replace it, not read it back)
                'dob'              => ['label' => 'Date of Birth', 'type' => 'date', 'sensitive' => true],
                'pan_number'       => ['label' => 'PAN Card', 'type' => 'pan', 'max' => 10, 'sensitive' => true, 'placeholder' => 'e.g. ABCDE1234F'],
                'certification'    => ['label' => 'Certification / Verification', 'type' => 'text', 'max' => 200],
                'status'           => ['label' => 'Candidate Status', 'type' => 'select', 'options' => CANDIDATE_STATUSES, 'default' => 'New', 'required' => true],
                'recruiter_id'     => ['label' => 'Assigned Recruiter', 'type' => 'user'],
                'skills'           => ['label' => 'Skills', 'type' => 'textarea', 'max' => 5000, 'wide' => true],
                // v1.9.11: formatted summary of the profile (migration 016)
                'profile_summary'  => ['label' => 'Candidate Profile Summary', 'type' => 'richtext', 'max' => 200000, 'wide' => true, 'height' => 240, 'needs' => 'rich',
                                       'placeholder' => 'Key experience, projects and strengths for this requirement'],
                'notes'            => ['label' => 'Notes', 'type' => 'textarea', 'max' => 5000, 'wide' => true],
            ],
        ],

        'submissions' => [
            'table'       => 'submissions',
            'alias'       => 's',
            'singular'    => 'submission',
            'code_col'    => 'sub_code',
            'code_format' => 'SUB-%05d',
            'title_col'   => 'sub_code',
            'owner_col'   => 'recruiter_id',
            'select'      => 's.*, c.full_name AS candidate_name, c.cand_code AS candidate_code, r.req_code AS requirement_code, r.title AS requirement_title,
                              sc.name AS client_name, sc.type AS client_type, ec.name AS end_client_name, u.full_name AS recruiter_name,
                              c.phone AS candidate_phone, c.email AS candidate_email,
                              (SELECT CONCAT(i.scheduled_at, \'|\', i.round) FROM interviews i WHERE i.submission_id = s.id AND i.deleted_at IS NULL
                                 AND i.status = \'Scheduled\' AND i.scheduled_at >= (NOW() - INTERVAL 2 HOUR) ORDER BY i.scheduled_at LIMIT 1) AS next_interview,
                              (SELECT COUNT(*) FROM interviews i WHERE i.submission_id = s.id AND i.deleted_at IS NULL) AS interview_count',
            'from'        => 'submissions s
                              JOIN candidates c ON c.id = s.candidate_id
                              JOIN requirements r ON r.id = s.requirement_id
                              JOIN clients sc ON sc.id = s.submitted_to_client_id
                              LEFT JOIN clients ec ON ec.id = s.end_client_id
                              LEFT JOIN users u ON u.id = s.recruiter_id',
            'search'      => ['s.sub_code', 'c.full_name', 'r.title', 'r.req_code', 'sc.name', 'ec.name', 's.notes'],
            'sort'        => ['candidate' => 'c.full_name', 'requirement' => 'r.req_code', 'client' => 'sc.name', 'end_client' => 'ec.name',
                              'status' => 's.status', 'followup' => 's.followup_date', 'recruiter' => 'u.full_name', 'created' => 's.id', 'code' => 's.id',
                              'submitted' => 's.submitted_at'], // v1.9.26: Submitted Date column
            'date_filters'=> ['submitted' => 's.submitted_at'], // v1.9.26: submitted_from / submitted_to (YYYY-MM-DD)
            'default_sort'=> ['submitted', 'desc'], // v1.9.27: latest submitted first
            'filters'     => ['status' => 's.status', 'requirement_id' => 's.requirement_id', 'recruiter_id' => 's.recruiter_id', 'client_id' => 's.submitted_to_client_id'],
            'fields'      => [
                'candidate_id'   => ['label' => 'Candidate', 'type' => 'candidate', 'required' => true],
                'requirement_id' => ['label' => 'Requirement', 'type' => 'requirement', 'required' => true],
                'status'         => ['label' => 'Submission Status', 'type' => 'select', 'options' => SUBMISSION_STATUSES, 'default' => 'Submitted', 'required' => true],
                'followup_date'  => ['label' => 'Next Follow-up', 'type' => 'date'],
                'recruiter_id'   => ['label' => 'Recruiter', 'type' => 'user'],
                'submit_direct'  => ['label' => 'Submit directly to the end client (only for requirements where this is authorised)', 'type' => 'checkbox', 'virtual' => true, 'wide' => true],
                'notes'          => ['label' => 'Client Feedback / Notes', 'type' => 'textarea', 'max' => 5000, 'wide' => true],
            ],
        ],

        'clients' => [
            'table'       => 'clients',
            'alias'       => 'cl',
            'singular'    => 'client',
            'code_col'    => null,
            'title_col'   => 'name',
            'owner_col'   => null,
            'select'      => 'cl.*, (SELECT COUNT(*) FROM requirements r WHERE r.deleted_at IS NULL AND (r.client_id = cl.id OR r.end_client_id = cl.id OR r.payroll_client_id = cl.id)) AS requirement_count'
                             // v1.9.4: every phone number and email address, primary first
                             . (client_contacts_ready() ? ", (SELECT GROUP_CONCAT(cc.value ORDER BY cc.is_primary DESC, cc.sort_order, cc.id SEPARATOR '|~|') FROM client_contacts cc WHERE cc.client_id = cl.id AND cc.kind = 'email') AS all_emails,
                                (SELECT GROUP_CONCAT(cc.value ORDER BY cc.is_primary DESC, cc.sort_order, cc.id SEPARATOR '|~|') FROM client_contacts cc WHERE cc.client_id = cl.id AND cc.kind = 'phone') AS all_phones" : ''),
            'from'        => 'clients cl',
            'search'      => array_merge(['cl.name', 'cl.type', 'cl.contact_person', 'cl.email', 'cl.phone', 'cl.notes', 'cl.location'],
                                         client_contacts_ready() ? ["(SELECT GROUP_CONCAT(cc.value SEPARATOR ' ') FROM client_contacts cc WHERE cc.client_id = cl.id)"] : []),
            'sort'        => ['name' => 'cl.name', 'type' => 'cl.type', 'contact' => 'cl.contact_person', 'status' => 'cl.status', 'created' => 'cl.created_at'],
            'default_sort'=> ['name', 'asc'],
            'filters'     => ['type' => 'cl.type', 'status' => 'cl.status'],
            'fields'      => [
                'name'           => ['label' => 'Client Name', 'type' => 'text', 'required' => true, 'max' => 150],
                'type'           => ['label' => 'Relationship', 'type' => 'select', 'options' => CLIENT_TYPES, 'default' => 'Direct Client', 'required' => true],
                'contact_person' => ['label' => 'Contact Person', 'type' => 'text', 'max' => 150],
                // v1.9.4: several of each, one primary (stored in client_contacts; the primary is also kept here)
                'email'          => ['label' => 'Email Address', 'type' => 'contacts', 'kind' => 'email', 'max' => 190, 'wide' => true],
                'phone'          => ['label' => 'Phone Number', 'type' => 'contacts', 'kind' => 'phone', 'max' => 40, 'wide' => true],
                'location'       => ['label' => 'Location', 'type' => 'text', 'max' => 150],
                'status'         => ['label' => 'Status', 'type' => 'select', 'options' => CLIENT_STATUSES, 'default' => 'Active', 'required' => true],
                'notes'          => ['label' => 'Notes', 'type' => 'textarea', 'max' => 5000, 'wide' => true],
            ],
        ],

        // v1.9: placements (a joined submission with its commercial terms)
        'placements' => [
            'table'       => 'placements',
            'alias'       => 'pl',
            'singular'    => 'placement',
            'code_col'    => 'plc_code',
            'code_format' => 'PLC-%05d',
            'title_col'   => 'plc_code',
            'owner_col'   => 'recruiter_id',
            'select'      => 'pl.*, s.sub_code, s.status AS submission_status, s.candidate_id, s.requirement_id, s.submitted_to_client_id AS client_id,
                              c.full_name AS candidate_name, c.cand_code AS candidate_code, r.req_code AS requirement_code, r.title AS requirement_title,
                              sc.name AS client_name, ec.name AS end_client_name, u.full_name AS recruiter_name, cu.full_name AS created_by_name,
                              CASE WHEN pl.rate_type = \'One-time fee\' THEN pl.bill_rate ELSE pl.bill_rate - COALESCE(pl.pay_rate, 0) END AS margin,
                              CASE WHEN pl.bill_rate > 0 AND (pl.pay_rate IS NOT NULL OR pl.rate_type = \'One-time fee\')
                                   THEN ROUND((CASE WHEN pl.rate_type = \'One-time fee\' THEN pl.bill_rate ELSE pl.bill_rate - pl.pay_rate END) * 100 / pl.bill_rate, 1) END AS margin_pct',
            'from'        => 'placements pl
                              JOIN submissions s ON s.id = pl.submission_id
                              JOIN candidates c ON c.id = s.candidate_id
                              JOIN requirements r ON r.id = s.requirement_id
                              JOIN clients sc ON sc.id = s.submitted_to_client_id
                              LEFT JOIN clients ec ON ec.id = s.end_client_id
                              LEFT JOIN users u ON u.id = pl.recruiter_id
                              LEFT JOIN users cu ON cu.id = pl.created_by',
            'search'      => ['pl.plc_code', 'c.full_name', 'c.cand_code', 's.sub_code', 'r.req_code', 'r.title', 'sc.name', 'ec.name', 'pl.notes'],
            'sort'        => ['code' => 'pl.id', 'candidate' => 'c.full_name', 'client' => 'sc.name', 'start' => 'pl.start_date', 'bill' => 'pl.bill_rate',
                              'margin' => 'margin', 'status' => 'pl.status', 'recruiter' => 'u.full_name', 'created' => 'pl.id'],
            'default_sort'=> ['start', 'desc'],
            'filters'     => ['status' => 'pl.status', 'client_id' => 's.submitted_to_client_id', 'recruiter_id' => 'pl.recruiter_id'],
            'fields'      => [
                'submission_id' => ['label' => 'Submission (Selected / Joined)', 'type' => 'submission', 'required' => true, 'wide' => true],
                'start_date'    => ['label' => 'Start Date', 'type' => 'date', 'required' => true],
                'end_date'      => ['label' => 'End Date (contract end, if known)', 'type' => 'date'],
                'rate_type'     => ['label' => 'Rate Type', 'type' => 'select', 'options' => PLACEMENT_RATE_TYPES, 'default' => 'Monthly', 'required' => true],
                'currency'      => ['label' => 'Currency', 'type' => 'select', 'options' => CURRENCIES, 'default' => 'INR', 'required' => true],
                'bill_rate'     => ['label' => 'Bill Rate (to the client)', 'type' => 'money', 'required' => true, 'placeholder' => 'e.g. 150000'],
                'pay_rate'      => ['label' => 'Pay Rate (to the candidate)', 'type' => 'money', 'placeholder' => 'Leave empty for a one-time fee'],
                'status'        => ['label' => 'Placement Status', 'type' => 'select', 'options' => PLACEMENT_STATUSES, 'default' => 'Active', 'required' => true],
                'notes'         => ['label' => 'Notes', 'type' => 'textarea', 'max' => 5000, 'wide' => true],
            ],
        ],
    ];
}

function entity(string $key): ?array
{
    static $all = null;
    if ($all === null) {
        $all = entities();
        // v1.9.6: the JD file fields appear only once migration 015 has added their columns
        if (!jd_ready()) {
            $all['requirements']['fields'] = array_filter($all['requirements']['fields'], fn($f) => ($f['needs'] ?? '') !== 'jd');
        }
        // v1.9.13: the client's Requirement ID appears (form, search, column filter) only once migration 017 is imported
        if (reqid_ready()) {
            $all['requirements']['search'][] = 'r.client_req_id';
            $all['requirements']['col_search']['f_requirement'][] = 'r.client_req_id';
        } else {
            $all['requirements']['fields'] = array_filter($all['requirements']['fields'], fn($f) => ($f['needs'] ?? '') !== 'reqid');
        }
        // v1.9.22: Shift appears (form, search, Location column filter) only once migration 018 is imported
        if (shift_ready()) {
            $all['requirements']['search'][] = 'r.shift';
            $all['requirements']['col_search']['f_location'][] = 'r.shift';
        } else {
            $all['requirements']['fields'] = array_filter($all['requirements']['fields'], fn($f) => ($f['needs'] ?? '') !== 'shift');
        }
        // v1.9.58: Sample Resumes appear only once migration 021 has added their table
        if (!samples_ready()) {
            $all['requirements']['fields'] = array_filter($all['requirements']['fields'], fn($f) => ($f['needs'] ?? '') !== 'samples');
        }
        // v1.9.29: Mandatory Certification has no length limit only once migration 019 has widened its column
        if (!cert_rich_ready() && isset($all['requirements']['fields']['certification'])) {
            $all['requirements']['fields']['certification']['max'] = 200; // old VARCHAR(200) column until 019 is imported
        }
        // v1.9.11: the new rich text fields appear only once migration 016 has added their columns
        if (!rich_ready()) {
            foreach ($all as $k => $def) {
                $all[$k]['fields'] = array_filter($def['fields'], fn($f) => ($f['needs'] ?? '') !== 'rich');
            }
        }
    }
    return $all[$key] ?? null;
}

/** v1.9.25: true when migration 019 has made requirements.certification a MEDIUMTEXT column. */
function cert_rich_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $st = db()->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requirements' AND COLUMN_NAME = 'certification'");
            $ok = in_array(strtolower((string) $st->fetchColumn()), ['mediumtext', 'longtext'], true);
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** v1.9.22: true when migration 018 (requirements.shift) has been imported. */
function shift_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT shift FROM requirements LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** v1.9.13: true when migration 017 (requirements.client_req_id) has been imported. */
function reqid_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT client_req_id FROM requirements LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** v1.9.6: true when migration 015 (requirements.jd_source / jd_file / jd_original) has been imported. */
function jd_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT jd_source, jd_file, jd_original FROM requirements LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** v1.9.58: true when migration 021 (table requirement_sample_resumes) has been imported. */
function samples_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT id FROM requirement_sample_resumes LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** v1.9.58: folder for sample resumes (next to uploads/resumes; uploads/.htaccess denies direct access). */
function samples_dir(): string
{
    return dirname(UPLOAD_DIR) . '/sample-resumes';
}

/** v1.9.6: folder for client JD files (next to uploads/resumes; uploads/.htaccess denies direct access). */
function jd_dir(): string
{
    return dirname(UPLOAD_DIR) . '/client-jd';
}

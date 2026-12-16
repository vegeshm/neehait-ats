Neeha IT ATS v1.9.15 - Resume upload and automatic candidate details
=====================================================================
Includes v1.9.12, v1.9.13 and v1.9.14.

WHAT CHANGED (every Add Candidate form: Candidate Tracker page AND the "+ Add Candidate"
pop-up on Client Requirements; both use the same form)
1. Resume (PDF, DOC, DOCX) is the first field. Choosing a file reads it at once (no extra
   button) with a "Reading the resume..." spinner; Save is locked until reading finishes.
2. Fills these fields when the resume states them (fields filled from the resume turn green):
   name, email, mobile, alternate mobile, current location, current company, current
   designation (NEW), total experience, relevant experience, skills, certification,
   educational qualifications (NEW), previous employment details (NEW), LinkedIn profile
   URL (NEW), current CTC, expected CTC, notice period (and DOB / PAN when labelled).
   - Nothing is guessed: CTC, relevant experience, designation etc. are taken only when the
     resume labels them (e.g. "Current CTC: 14.5 LPA") or says "working as X at Y".
     Anything not found stays empty.
   - Values you typed are never overwritten. Choosing a different resume clears the values
     that came from the previous resume (unless you edited them) before filling again.
   - Requirement, client, recruiter, status and date are never changed by the resume.
3. Duplicate warning straight after reading (and when email / mobile is changed):
   "Existing candidate: Rahul Verma (CDB-00001) has the same email..." or, if that person is
   already on this requirement, a red "Already added ... Saving will be refused".
   The save still runs the full duplicate checks as before.
4. Scanned PDF resumes: read with OCR when the server has pdftoppm + tesseract (first 4
   pages). If the server has no OCR tool, the form says so and you type the details.
5. Nothing is saved until you press Save / Save & Submit. The resume file is stored as before
   (random file name in uploads/resumes, protected from direct access; name kept in MySQL).
6. New details are shown in View Candidate and in the CSV export. Designation and education are
   also copied to the Candidate Database profile.

OCR NOTE (live server)
- Most cPanel shared hosting does not have tesseract. Normal (text) PDFs, DOC and DOCX work
  everywhere. To enable OCR, ask the host to install "tesseract-ocr" and "poppler-utils"
  and allow shell_exec for PHP.

DATABASE - migration 018 (4 new optional columns on candidates). Until it is imported the new
fields stay hidden and everything else works.
LIVE-neehaits_ats-update-v1.9.15.sql = 017 + 018 (re-runnable; fine if 017 is already in).

FILES (15, cumulative since v1.9.11)
  includes/bootstrap.php (1.9.15), modules.php, crud.php, mailer.php, client-email.php, footer.php,
  resume-parse.php, candidate-db.php; ajax/crud.php, ajax/resume-parse.php;
  assets/js/app.js, assets/js/datatables-grid.js, assets/css/app.css;
  database/migrations/017_client_requirement_id.sql, 018_candidate_resume_fields.sql

INSTALL - LIVE
1. phpMyAdmin -> neehaits_ats -> Import LIVE-neehaits_ats-update-v1.9.15.sql -> Go (FIRST).
2. Back up public_html/neehait_ats, upload neehait_ats-v1.9.15-resume-autofill.zip there and
   Extract (overwrite). Unsure of the live version? Use neehait_ats-v1.9.15-FULL.zip instead
   (no config/config.php or config/mail.php inside).
3. Ctrl+F5. Footer shows v1.9.15.

LOCAL XAMPP
- Files are copied. phpMyAdmin -> neehait_ats -> Import
  database\migrations\017_client_requirement_id.sql (if not done) and 018_candidate_resume_fields.sql.

TESTED (PHP 8.3 + MariaDB 10.11, Chromium)
- DOCX, text PDF and scanned PDF (OCR) of the same resume: all 17 details read correctly.
- A resume without CTC / LinkedIn / company: those fields stay empty.
- Requirements pop-up: requirement and client unchanged after reading; Save & Submit stored the
  new fields, profile designation / education and SUB-00001.
- Duplicate warning shown for the same email + phone; switching resumes clears the old values.
- Before migration 018: new fields hidden, form and reading still work. 018 imported twice OK.

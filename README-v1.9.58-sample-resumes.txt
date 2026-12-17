NEEHA ATS v1.9.58 - Sample resumes on Client Requirements
=========================================================
Date: 17-12-2026          Database changes: YES (migration 021, one new table)

WHAT'S NEW
   - At the bottom of the Add New Client Requirement form (and Edit Requirement)
     there is a new "Sample Resumes" box with a "+ Add sample resumes" button.
   - Pick one or more files at once (hold Ctrl or Shift in the file window).
     You can click the button again to add more files.
   - Every chosen file shows as a chip in a row: file name, size and an x.
     Click x to take that file off before saving. Same file chosen twice is
     added once. Wrong types (anything but PDF, DOC, DOCX) or files over the
     resume size limit are not added and a red message says why.
   - The files are uploaded and saved when you click Save; the message says
     e.g. "Requirement added. 3 sample resumes saved."
   - Edit Requirement shows the saved files as chips: click the name to open,
     x to remove it (removed when you save), and add more files.
   - View Requirement lists the files under "Sample Resumes (N)" with
     View (PDF) and Download links, who uploaded them and when.
   - Up to 20 sample resumes per requirement.
   - Files are stored in uploads/sample-resumes (never served directly).
     Only users who can see the requirement can open them (recruiters: only
     their assigned requirements). Opening / downloading is in Activity Logs.
   - If a file is rejected by the server (e.g. not a real PDF), nothing is
     saved and the chips stay, so you can remove that file and save again.

DATABASE: migration 021_requirement_sample_resumes.sql (re-runnable)
   Creates table requirement_sample_resumes (requirement_id, stored file,
   original name, size, uploaded_by, created_at). Nothing else is changed.
   Until 021 is imported the form simply does not show the Sample Resumes box.

UPLOAD LIMITS
   .user.ini and .htaccess now allow post_max_size 64M (was 12M) so several
   files can be sent in one save; each file is still limited by the resume
   size setting (Settings) and upload_max_filesize 10M. max_file_uploads 25.
   If your host ignores .user.ini, set post_max_size = 64M in
   cPanel -> MultiPHP INI Editor. The form warns before sending if all chosen
   files together are over the server limit.

LIVE (neehaitservices.com/neehait_ats):
   1. cPanel phpMyAdmin -> database neehaits_ats -> Import
      LIVE-neehaits_ats-update-v1.9.58.sql  (BEFORE uploading the files).
   2. Upload neehait_ats-v1.9.58-sample-resumes.zip into neehait_ats -> Extract (overwrite).
   3. Ctrl+F5. Menu footer should read v1.9.58.
LOCAL (XAMPP): files already written. Import
   database/migrations/021_requirement_sample_resumes.sql in phpMyAdmin (db neehait_ats). Ctrl+F5.

FILES CHANGED SINCE v1.9.57 (10 files)
   includes/modules.php        (Sample Resumes field, samples_ready(), samples_dir(), SAMPLE_RESUMES_MAX)
   includes/crud.php           (save / remove files with the requirement, upload_list(), requirement_samples())
   includes/bootstrap.php      (APP_VERSION 1.9.58)
   ajax/crud.php               (requirement "get" returns its sample resumes; clearer too-large message)
   ajax/sample-resume.php      (NEW: view / download one sample resume)
   assets/js/app.js            (chips with x, sending the files, View Requirement list)
   assets/css/app.css          (new block at the end, "v1.9.58")
   .user.ini, .htaccess        (post_max_size 64M, max_file_uploads 25)
   database/migrations/021_requirement_sample_resumes.sql (NEW)

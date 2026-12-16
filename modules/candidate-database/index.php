<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('candidate_database', 'view');

$fields = [];
foreach (cdb_fields() as $name => [$label, $max, $type, $group]) {
    if ($group === 'private' && !cdb_is_director()) {
        continue; // private fields are not even offered to recruiters
    }
    $fields[] = ['name' => $name, 'label' => $label, 'max' => $max, 'type' => $type, 'group' => $group];
}
$page = ['key' => 'candidate_database', 'title' => 'Candidate Database', 'scripts' => ['candidate-db.js'], 'datatables' => true, // v1.9.17
         'subtitle' => 'Shared candidate profiles · search, import and link them to requirements',
         'config' => [
             'fields' => $fields,
             'requirements' => array_map(fn($r) => ['id' => (int) $r['id'], 'label' => $r['req_code'] . ' · ' . $r['title'], 'status' => $r['status']], lookup_requirements()),
             'canAdd' => can('candidate_database', 'add'),
             'canEdit' => can('candidate_database', 'edit'),
             'canLink' => can('candidates', 'add'),
             'canImport' => cdb_can_import(),
             'director' => cdb_is_director(),
             'chunk' => CDB_IMPORT_CHUNK,
             'rowsPerPage' => CDB_PAGE_SIZE, // v1.9.17 DataTables page length (10 / 25 / 50 / 100)
         ]];
require APP_ROOT . '/includes/header.php';
?>
<section id="candidateDb">
  <div class="panel">
    <div class="cdb-head">
      <h3>Candidate Database</h3>
      <div class="cdb-buttons" id="cdbButtons"></div>
    </div>
    <div class="fields cdb-filters">
      <label class="cdb-kw">Search candidates<input id="cdbSkills" type="search" autocomplete="off" placeholder="Name, email, mobile, skills, company, designation, location…" aria-describedby="cdbHint">
        <span class="hint" id="cdbHint">Several words are all matched (e.g. <i>java spring hyderabad</i>). Use "quotes" for an exact phrase.</span></label>
      <label>Current or preferred location<input id="cdbLocation" type="search" autocomplete="off"></label>
      <label>Minimum years of experience<input id="cdbExp" type="number" min="0" max="60" step="0.5"></label>
      <label>Link candidates to requirement<select id="cdbTarget"><option value="">Select a requirement</option></select></label>
    </div>
    <p class="cdb-tools"><button class="secondary" id="cdbReset" type="button">Clear search / Reset filters</button>
      <label class="info">Keywords <select id="cdbMatch"><option value="all">Match all keywords</option><option value="any">Match any keyword</option></select></label>
      <label class="info">Sort <select id="cdbSort"><option value="match">Best match for the requirement</option><option value="recent">Newest first</option><option value="name">Name</option><option value="experience">Most experience</option><option value="" hidden>Column order</option></select></label></p>
    <div id="cdbResults"><div id="cdbInfo"></div><div id="cdbGrid"></div></div>
  </div>
</section>

<dialog id="importDialog" class="wide-dialog">
  <h3>Import candidate profiles</h3>
  <p class="muted">Excel workbook (.xlsx). The first row of the sheet must hold the column headings; “Candidate Name” is required.
    Rows without a name or without any contact detail, and possible duplicates (same email, mobile or secondary number), are skipped and listed for review.
    Any number of rows: large sheets are checked and imported in parts of 500, with a progress bar. <a href="<?= e(url('assets/samples/candidate-database-import-sample.xlsx')) ?>" download>Download sample Excel</a></p>
  <div class="fields">
    <label>Excel workbook<input id="xlsFile" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"></label>
    <label>Worksheet<select id="xlsSheet"></select></label>
  </div>
  <div id="xlsPreview" class="cdb-preview">Select a workbook to preview the import.</div>
  <div class="actions">
    <button class="secondary" type="button" data-close>Close</button>
    <button class="primary" type="button" id="xlsCommit" disabled>Import ready profiles</button>
  </div>
</dialog>
<?php require APP_ROOT . '/includes/footer.php';

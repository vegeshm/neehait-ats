<?php defined('APP_ROOT') or exit; $page = $page ?? []; ?>
<p class="footer"><?= e(setting('company_name', 'Neeha IT Services')) ?> · <?= e(setting('app_name', 'NEEHA ATS')) ?> v<?= APP_VERSION ?> · Records are stored in MySQL and every change is logged.</p>
</main>
</div>

<!-- Shared add/edit dialog (same structure as the prototype's #modal) -->
<dialog id="modal">
  <h3 id="modalTitle"></h3>
  <form id="entryForm" novalidate>
    <div id="formAlert" class="form-alert hidden"></div>
    <div class="dlg-scroll"><div id="formFields" class="fields"></div></div>
    <div class="actions">
      <button type="button" class="secondary" data-close>Cancel</button>
      <button class="primary" type="submit" id="formSave">Save</button>
    </div>
  </form>
</dialog>

<!-- Shared details dialog (prototype's #detailModal) -->
<dialog id="detailModal" class="wide-dialog">
  <h3 id="detailTitle"></h3>
  <div class="dlg-scroll"><div id="detailBody"></div></div>
  <div class="actions" id="detailActions">
    <button class="secondary" data-close>Close</button>
  </div>
</dialog>

<!-- Confirmation dialog -->
<dialog id="confirmModal" class="narrow">
  <h3 id="confirmTitle">Are you sure?</h3>
  <p id="confirmText" class="muted"></p>
  <div class="actions">
    <button class="secondary" data-close>Cancel</button>
    <button class="dangerbtn" id="confirmOk">Delete</button>
  </div>
</dialog>

<div class="toast-zone" id="toasts" aria-live="polite"></div>

<script src="<?= e(url('assets/plugins/jquery/jquery.min.js')) ?>"></script>
<script src="<?= e(url('assets/plugins/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<?php if (!empty($page['chart'])): ?><script src="<?= e(url('assets/plugins/chartjs/chart.umd.min.js')) ?>"></script><?php endif; ?>
<script>window.ATS = <?= json_encode([
    'base' => base_url(),
    'perms' => (object) permissions_for_js(),
    'seesAll' => sees_all(),
    'isAdmin' => is_admin(),
    'me' => ['id' => (int) current_user()['id'], 'name' => current_user()['full_name']],
    'config' => $page['config'] ?? null,
    // v1.7 contact buttons: country code for 10-digit mobiles, company name for the WhatsApp greeting
    'waCountry' => preg_replace('/\D+/', '', (string) setting('whatsapp_country_code', '91')),
    'company' => (string) setting('company_name', 'Neeha IT Services'),
    'staleDays' => setting_int('followup_stale_days', 5),
    // v1.9: placement form on the Submissions list, details and pipeline board
    // v1.9.5: "Submit to Client" from a Candidate Tracker entry
    'submissionConfig' => ($page['key'] ?? '') === 'candidates' && can('submissions', 'add') ? module_page_config('submissions') : null,
    // v1.9.14: "Add Candidate" on Client Requirements rows (tracker entry + client submission)
    'candidateConfig' => ($page['key'] ?? '') === 'requirements' && can('candidates', 'add') && can('submissions', 'add') ? module_page_config('candidates') : null,
    'placementConfig' => ($page['key'] ?? '') === 'submissions' && v19_ready() && can('placements', 'add') ? module_page_config('placements') : null,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<?php if (!empty($page['datatables'])): ?><script src="<?= e(url('assets/plugins/datatables/dataTables.min.js')) ?>?v=2.1.8"></script>
<script src="<?= e(url('assets/js/datatables-grid.js')) ?>?v=<?= APP_VERSION ?>"></script>
<?php endif; ?>
<script src="<?= e(url('assets/js/rich-text.js')) ?>?v=<?= APP_VERSION ?>"></script>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= APP_VERSION ?>"></script>
<?php foreach ($page['scripts'] ?? [] as $s): ?><script src="<?= e(url('assets/js/' . $s)) ?>?v=<?= APP_VERSION ?>"></script>
<?php endforeach; ?>
</body>
</html>

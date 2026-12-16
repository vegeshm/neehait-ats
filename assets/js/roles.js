/* Roles & permissions matrix. Uses ATS.matrixHtml from users.js if present, else its own copy. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, cfg = ATS.config, roles = [], current = null;
  var ACTIONS = ['view', 'add', 'edit', 'delete', 'export', 'import', 'approve'];

  function matrix(modules, perms, disabled) {
    var section = null, h = '<table class="matrix"><thead><tr><th>Module</th>' + ACTIONS.map(function (a) { return '<th>' + a.charAt(0).toUpperCase() + a.slice(1) + '</th>'; }).join('') + '</tr></thead><tbody>';
    modules.forEach(function (m) {
      if (m.section !== section) { section = m.section; h += '<tr class="section"><td colspan="8">' + esc(section) + '</td></tr>'; }
      h += '<tr><td><b>' + esc(m.name) + '</b><br><span class="info">' + esc(m.description || '') + '</span></td>' + ACTIONS.map(function (a) {
        if (m.actions.indexOf(a) < 0) return '<td class="na">—</td>';
        var c = !!(perms[m.module_key] && perms[m.module_key][a]);
        return '<td><input type="checkbox" name="perm[' + esc(m.module_key) + '][' + a + ']" value="1"' + (c ? ' checked' : '') + (disabled ? ' disabled' : '') + ' aria-label="' + esc(m.name + ' ' + a) + '"></td>';
      }).join('') + '</tr>';
    });
    return h + '</tbody></table>';
  }
  $(document).on('change', '.matrix input[type=checkbox]', function () {
    var key = (this.name.match(/\]\[(.+?)\]$/) || [])[1], $row = $(this).closest('tr');
    if (key === 'view' && !this.checked) $row.find('input').prop('checked', false);
    if (key && key !== 'view' && this.checked) $row.find('input[name$="[view]"]').prop('checked', true);
  });

  function loadRoles(selectId) {
    ATS.get('ajax/roles.php', { action: 'list' }).done(function (d) {
      roles = d.rows;
      $('#roleSelect').html(roles.map(function (r) { return '<option value="' + r.id + '">' + esc(r.name) + ' (' + r.user_count + ' user' + (+r.user_count === 1 ? '' : 's') + ')</option>'; }).join(''));
      if (selectId) $('#roleSelect').val(selectId);
      showRole(+$('#roleSelect').val());
    });
  }
  function showRole(id) {
    ATS.get('ajax/roles.php', { action: 'get', id: id }).done(function (d) {
      current = d.row;
      var locked = d.row.slug === 'admin';
      $('#roleInfo').html('<b>' + esc(d.row.name) + '</b>' + (d.row.description ? ' · ' + esc(d.row.description) : '') +
        (locked ? '<br>The administrator role always has full access. It cannot be limited, so one account can always manage the system.' : ''));
      $('#matrix').html(matrix(d.modules, locked ? Object.fromEntries(d.modules.map(function (m) { return [m.module_key, Object.fromEntries(m.actions.map(function (a) { return [a, true]; }))]; })) : d.perms, locked || !cfg.canEdit));
      $('#saveMatrix').toggle(!locked);
      $('#deleteRole').toggleClass('hidden', !!+d.row.is_system);
    });
  }
  $('#roleSelect').on('change', function () { showRole(+this.value); });
  $('#roleForm').on('submit', function (e) {
    e.preventDefault();
    var obj = { action: 'save_perms', id: current.id };
    $(this).serializeArray().forEach(function (p) { obj[p.name] = p.value; });
    var $b = $('#saveMatrix'); ATS.busy($b, true);
    ATS.post('ajax/roles.php', obj).done(function (r) { ATS.toast(r.message); }).always(function () { ATS.busy($b, false); });
  });
  function roleForm(r) {
    $('#modalTitle').text(r ? 'Rename role' : 'New role');
    $('#formFields').html('<label class="wide" data-field="name">Role name <span class="req">*</span><input name="name" required maxlength="100" value="' + esc(r ? r.name : '') + '"></label>' +
      '<label class="wide" data-field="description">Description<input name="description" maxlength="255" value="' + esc(r ? r.description : '') + '"></label>' +
      (r ? '' : '<p class="info wide">New roles start with Dashboard access only. Tick what they need after saving.</p>'));
    $('#formAlert').addClass('hidden');
    $('#entryForm').off('submit').on('submit', function (e) {
      e.preventDefault();
      var $f = $(this), data = Object.fromEntries(new FormData(this));
      data.action = 'save'; data.id = r ? r.id : 0;
      ATS.post('ajax/roles.php', data).done(function (res) { document.getElementById('modal').close(); ATS.toast(res.message); loadRoles(res.id); })
        .fail(function (x) { if (x.status === 422) ATS.showErrors($f, (x.responseJSON || {}).errors, (x.responseJSON || {}).message); });
    });
    document.getElementById('modal').showModal();
  }
  $('#addRole').on('click', function () { roleForm(null); });
  $('#renameRole').on('click', function () { roleForm(current); });
  $('#deleteRole').on('click', function () {
    ATS.confirm({ title: 'Delete role ' + current.name + '?', text: 'Only roles with no users can be deleted.' }).then(function (ok) {
      if (ok) ATS.post('ajax/roles.php', { action: 'delete', id: current.id }).done(function (r) { ATS.toast(r.message); loadRoles(); });
    });
  });
  loadRoles();
})(jQuery);

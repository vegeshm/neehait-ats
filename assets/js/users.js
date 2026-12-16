/* User management: list, add/edit, activate/deactivate, delete, reset link, details, custom permissions. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, cfg = ATS.config;

  /* v1.9.21: row action icons (inline SVG, title = hover tooltip) */
  var USER_ICONS = {
    view: '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>',
    perms: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
    reset: '<circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.8-9.8"/><path d="m17 6 3 3"/><path d="m14.5 8.5 2 2"/>',
    deactivate: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 8 5 5M22 8l-5 5"/>',
    activate: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
    'delete': '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/>'
  };
  function userBtn(act, label, cls, icon) {
    return '<button type="button" class="' + cls + '" data-act="' + act + '" title="' + label + '" aria-label="' + label + '">' +
      '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + USER_ICONS[icon || act] + '</svg></button>';
  }

  var table = new ATS.DataTable({
    el: '#listTable', url: 'ajax/users.php', params: { action: 'list' }, empty: 'No users yet.', zero: 'No users match the current search or filters.', // v1.9.20
    onClear: function () { $('#userSearch').val(''); $('#userRole,#userStatus').val(''); table.clearFilters(); },
    columns: [
      { title: 'User ID', sort: 'id', render: function (u) { return '#' + esc(u.id); } },
      { title: 'Full Name', sort: 'name', render: function (u) { return '<b>' + esc(u.full_name) + '</b>' + (+u.id === ATS.me.id ? ' <span class="tag">you</span>' : ''); } },
      { title: 'Email', sort: 'email', render: function (u) { return esc(u.email); } },
      { title: 'Username', sort: 'username', render: function (u) { return esc(u.username); } },
      { title: 'Role', sort: 'role', render: function (u) { return '<span class="pill">' + esc(u.role_name) + '</span>' + (+u.override_count ? '<br><span class="info">+ ' + u.override_count + ' custom</span>' : ''); } },
      { title: 'Status', sort: 'status', render: function (u) { return ATS.statusTag(u.status === 'active' ? 'Active' : 'Inactive'); } },
      { title: 'Last Login', sort: 'last_login', render: function (u) { return u.last_login_at ? ATS.fmtDate(u.last_login_at, true) : '<span class="muted">Never</span>'; } },
      { title: 'Created', sort: 'created', render: function (u) { return ATS.fmtDate(u.created_at); } },
      { title: '', cls: 'actions-cell', render: function (u) {
        // v1.9.21: icon buttons with hover tooltips, same .icon-btn style as the other modules
        var self = +u.id === ATS.me.id, adminRow = u.role_slug === 'admin' && !cfg.isAdmin, h = userBtn('view', 'View', 'icon-btn');
        if (cfg.can.edit && !adminRow) {
          h += userBtn('edit', 'Edit', 'icon-btn');
          if (cfg.isAdmin && u.role_slug !== 'admin') h += userBtn('perms', 'Permissions', 'icon-btn');
          h += userBtn('reset', 'Reset password', 'icon-btn');
          if (!self) h += u.status === 'active' ? userBtn('toggle', 'Deactivate', 'icon-btn warn', 'deactivate') : userBtn('toggle', 'Activate', 'icon-btn ok', 'activate');
        }
        if (cfg.can['delete'] && !self && !adminRow) h += userBtn('delete', 'Delete', 'icon-btn danger');
        return '<span class="row-links">' + h + '</span>';
      } }
    ]
  });
  table.load();

  var timer;
  $('#userSearch').on('input', function () { var v = this.value; clearTimeout(timer); timer = setTimeout(function () { table.set({ q: v }); }, 250); });
  $('#userRole').on('change', function () { table.set({ role_id: this.value }); });
  $('#userStatus').on('change', function () { table.set({ status: this.value }); });
  $('#addUser').on('click', function () { openUser(null); });

  function openUser(u) {
    $('#modalTitle').text(u ? 'Edit User · ' + u.username : 'Add New User');
    var self = u && +u.id === ATS.me.id;
    $('#formFields').html(
      '<label data-field="full_name">Full Name <span class="req">*</span><input name="full_name" required maxlength="150" value="' + esc(u ? u.full_name : '') + '"></label>' +
      '<label data-field="email">Email <span class="req">*</span><input type="email" name="email" required maxlength="190" value="' + esc(u ? u.email : '') + '"></label>' +
      '<label data-field="username">Username <span class="req">*</span><input name="username" required maxlength="60" value="' + esc(u ? u.username : '') + '" autocomplete="off"></label>' +
      '<label data-field="phone">Phone<input name="phone" maxlength="40" value="' + esc(u ? u.phone : '') + '"></label>' +
      '<label data-field="role_id">Role <span class="req">*</span><select name="role_id"' + (self ? ' disabled' : '') + '>' + cfg.roles.map(function (r) {
        return '<option value="' + r.id + '"' + ((u ? +u.role_id === +r.id : r.slug === 'staff') ? ' selected' : '') + '>' + esc(r.name) + '</option>'; }).join('') +
        (u && !cfg.roles.some(function (r) { return +r.id === +u.role_id; }) ? '<option value="' + u.role_id + '" selected>' + esc(u.role_name) + '</option>' : '') + '</select>' +
        (self ? '<input type="hidden" name="role_id" value="' + u.role_id + '">' : '') + '</label>' +
      '<label data-field="status">Status<select name="status"' + (self ? ' disabled' : '') + '><option value="active">Active</option><option value="inactive"' + (u && u.status === 'inactive' ? ' selected' : '') + '>Inactive</option></select>' +
        (self ? '<input type="hidden" name="status" value="active">' : '') + '</label>' +
      '<label data-field="password" class="wide">' + (u ? 'New password (leave blank to keep the current one)' : 'Password <span class="req">*</span>') +
        '<span class="pw"><input type="password" name="password" autocomplete="new-password"' + (u ? '' : ' required') + '><button type="button" class="pwtoggle">Show</button></span>' +
        '<span class="hint">At least 8 characters, with a letter and a number.</span></label>' +
      '<label class="check wide"><input type="checkbox" name="must_change_password" value="1"' + (!u || +u.must_change_password ? ' checked' : '') + '> <span>Ask the user to choose a new password at next sign-in</span></label>');
    $('#formAlert').addClass('hidden');
    $('#entryForm').off('submit').on('submit', function (e) {
      e.preventDefault();
      var $f = $(this), $b = $('#formSave'), data = Object.fromEntries(new FormData(this));
      data.action = 'save'; data.id = u ? u.id : 0;
      ATS.busy($b, true);
      ATS.post('ajax/users.php', data).done(function (r) { document.getElementById('modal').close(); ATS.toast(r.message); table.load(); })
        .fail(function (x) { if (x.status === 422) ATS.showErrors($f, (x.responseJSON || {}).errors, (x.responseJSON || {}).message); })
        .always(function () { ATS.busy($b, false); });
    });
    document.getElementById('modal').showModal();
  }
  $(document).on('click', '.pwtoggle', function () { var i = $(this).siblings('input')[0]; i.type = i.type === 'password' ? 'text' : 'password'; $(this).text(i.type === 'password' ? 'Show' : 'Hide'); });

  table.$el.on('click', '[data-act]', function () {
    var id = $(this).closest('tr').data('id'), act = $(this).data('act');
    var u = table.data.rows.filter(function (r) { return +r.id === +id; })[0];
    if (act === 'edit') ATS.get('ajax/users.php', { action: 'get', id: id }).done(function (d) { openUser(d.row); });
    if (act === 'view') showUser(id);
    if (act === 'toggle') {
      ATS.confirm({ title: (u.status === 'active' ? 'Deactivate ' : 'Activate ') + u.full_name + '?', text: u.status === 'active' ? 'They will be signed out and cannot sign in until reactivated.' : 'They will be able to sign in again.', ok: u.status === 'active' ? 'Deactivate' : 'Activate', danger: u.status === 'active' })
        .then(function (ok) { if (ok) ATS.post('ajax/users.php', { action: 'toggle', id: id }).done(function (r) { ATS.toast(r.message); table.load(); }); });
    }
    if (act === 'delete') {
      ATS.confirm({ title: 'Delete ' + u.full_name + '?', text: 'This permanently removes the account. Records assigned to them become Unassigned; their activity history is kept. Consider Deactivate instead.' })
        .then(function (ok) { if (ok) ATS.post('ajax/users.php', { action: 'delete', id: id }).done(function (r) { ATS.toast(r.message); table.load(); }); });
    }
    if (act === 'reset') {
      ATS.confirm({ title: 'Create a password reset link?', text: 'A single-use link is created for ' + u.full_name + ' and emailed to ' + u.email + '. Any older link stops working.', ok: 'Create link', danger: false })
        .then(function (ok) {
          if (!ok) return;
          ATS.post('ajax/users.php', { action: 'reset', id: id }).done(function (r) {
            ATS.showDetail('Password reset link', '<p>' + (r.mail_mode === 'log' ? 'Email is in log mode (no mail server), so the message was written to <code>logs/mail.log</code>. Send this link to the user yourself:' : 'The link was emailed. You can also send it directly:') +
              '</p><p><input style="width:100%" readonly value="' + esc(r.link) + '" onclick="this.select()"></p><p class="info">Single use. Expires as set in Settings.</p>');
          });
        });
    }
    if (act === 'perms') openPerms(id);
  });

  function showUser(id) {
    ATS.get('ajax/users.php', { action: 'get', id: id }).done(function (d) {
      var u = d.row;
      var html = '<dl class="kv">' + [['User ID', '#' + u.id], ['Full name', u.full_name], ['Email', u.email], ['Username', u.username], ['Phone', u.phone || '—'], ['Role', u.role_name],
        ['Status', u.status], ['Must change password', +u.must_change_password ? 'Yes' : 'No'], ['Last login', u.last_login_at ? ATS.fmtDate(u.last_login_at, true) + ' from ' + (u.last_login_ip || '') : 'Never'],
        ['Created', ATS.fmtDate(u.created_at, true) + (u.created_by_name ? ' by ' + u.created_by_name : '')]].map(function (p) { return '<dt>' + esc(p[0]) + '</dt><dd>' + esc(p[1]) + '</dd>'; }).join('') + '</dl>' +
        '<h4 style="margin-top:18px;font-size:15px">Login history</h4>' +
        (d.logins.length ? '<div class="tablewrap"><table><thead><tr><th>When</th><th>Result</th><th>IP</th><th>Browser</th></tr></thead><tbody>' + d.logins.map(function (l) {
          return '<tr><td>' + ATS.fmtDate(l.created_at, true) + '</td><td>' + (+l.success ? '<span class="tag success">Success</span>' : '<span class="tag danger">Failed</span> <span class="info">' + esc(l.reason) + '</span>') + '</td><td>' + esc(l.ip) + '</td><td class="info">' + esc((l.user_agent || '').slice(0, 70)) + '</td></tr>';
        }).join('') + '</tbody></table></div>' : '<p class="muted">No sign-ins yet.</p>') +
        '<h4 style="margin-top:18px;font-size:15px">Recent activity</h4>' +
        (d.activity.length ? '<ul class="timeline">' + d.activity.map(function (a) { return '<li>' + esc(a.description) + '<br><span class="info">' + ATS.fmtDate(a.created_at, true) + '</span></li>'; }).join('') + '</ul>' : '<p class="muted">No activity yet.</p>');
      ATS.showDetail(u.full_name, html);
    });
  }

  /* ---------- custom permissions matrix ---------- */
  var ACTIONS = ['view', 'add', 'edit', 'delete', 'export', 'import', 'approve'];
  ATS.matrixHtml = function (modules, checkedFn, defaultFn, disabled) {
    var section = null, h = '<table class="matrix"><thead><tr><th>Module</th>' + ACTIONS.map(function (a) { return '<th>' + a.charAt(0).toUpperCase() + a.slice(1) + '</th>'; }).join('') + '</tr></thead><tbody>';
    modules.forEach(function (m) {
      if (m.section !== section) { section = m.section; h += '<tr class="section"><td colspan="' + (ACTIONS.length + 1) + '">' + esc(section) + '</td></tr>'; }
      h += '<tr><td><b>' + esc(m.name) + '</b><br><span class="info">' + esc(m.description || '') + '</span></td>' + ACTIONS.map(function (a) {
        if (m.actions.indexOf(a) < 0) return '<td class="na">—</td>';
        var c = checkedFn(m.module_key, a), d = defaultFn ? defaultFn(m.module_key, a) : c;
        return '<td><input type="checkbox" name="perm[' + esc(m.module_key) + '][' + a + ']" value="1" data-default="' + (d ? 1 : 0) + '"' + (c ? ' checked' : '') + (c !== d ? ' class="override"' : '') + (disabled ? ' disabled' : '') + ' aria-label="' + esc(m.name + ' ' + a) + '"></td>';
      }).join('') + '</tr>';
    });
    return h + '</tbody></table>';
  };
  $(document).on('change', '.matrix input[type=checkbox]', function () {
    $(this).toggleClass('override', (this.checked ? 1 : 0) !== +$(this).data('default'));
    var name = this.name.match(/^perm\[(.+?)\]\[(.+?)\]$/);
    if (!name) return;
    var $row = $(this).closest('tr');
    // Any other action needs View; unticking View clears the row
    if (name[2] === 'view' && !this.checked) $row.find('input').not(this).prop('checked', false).trigger('change.sync');
    if (name[2] !== 'view' && this.checked) $row.find('input[name$="[view]"]').prop('checked', true).trigger('change.sync');
  });
  $(document).on('change.sync', '.matrix input', function () { $(this).toggleClass('override', (this.checked ? 1 : 0) !== +$(this).data('default')); });

  function openPerms(id) {
    ATS.get('ajax/users.php', { action: 'perms_get', id: id }).done(function (d) {
      $('#permTitle').text('Custom permissions · ' + d.user.full_name + ' (' + d.user.role_name + ')');
      $('#permBody').html(ATS.matrixHtml(d.modules,
        function (m, a) { return !!(d.effective[m] && d.effective[m][a]); },
        function (m, a) { return !!(d.role[m] && d.role[m][a]); }));
      var dlg = document.getElementById('permModal');
      $('#permForm').off('submit').on('submit', function (e) {
        e.preventDefault();
        var data = $(this).serializeArray(); data.push({ name: 'action', value: 'perms_save' }, { name: 'id', value: id });
        var obj = {}; data.forEach(function (p) { obj[p.name] = p.value; });
        ATS.post('ajax/users.php', obj).done(function (r) { dlg.close(); ATS.toast(r.message); table.load(); });
      });
      $('#permReset').off('click').on('click', function () {
        ATS.post('ajax/users.php', { action: 'perms_save', id: id, reset: 1 }).done(function (r) { dlg.close(); ATS.toast(r.message); table.load(); });
      });
      dlg.showModal();
    });
  }
})(jQuery);

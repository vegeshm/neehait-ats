/* Activity log viewer. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc;
  // v1.9.38: tick boxes, row Delete icon and "Delete selected" for administrators only
  var del = ATS.logDelete({ url: 'ajax/activity.php', one: 'activity log entry', many: 'activity log entries',
    label: function (a) { return 'the "' + a.action + '" entry by ' + (a.user_name || 'system / deleted user') + ' (' + ATS.fmtDate(a.created_at, true) + ')'; } });
  var table = new ATS.DataTable({
    el: '#listTable', url: 'ajax/activity.php', params: { action: 'list' }, empty: 'No activity recorded yet.', zero: 'No activity matches these filters.', // v1.9.20
    onClear: function () { $('#logSearch,#logUser,#logModule,#logAction,#logFrom,#logTo').val(''); table.clearFilters(); },
    onLoad: function () { del.sync(); },
    columns: del.columns([
      { title: 'When', sort: 'created', render: function (a) { return ATS.fmtDate(a.created_at, true); } },
      { title: 'User', sort: 'user', render: function (a) { return esc(a.user_name || 'system / deleted user'); } },
      { title: 'Module', sort: 'module', render: function (a) { return '<span class="tag">' + esc(a.module.replace('_', ' ')) + '</span>'; } },
      { title: 'Action', sort: 'action', render: function (a) { return '<span class="tag ' + (a.action === 'delete' || a.action === 'denied' ? 'danger' : a.action === 'add' ? 'success' : 'grey') + '">' + esc(a.action) + '</span>'; } },
      { title: 'Description', render: function (a) { return esc(a.description) + (a.record_id ? ' <span class="info">#' + esc(a.record_id) + '</span>' : ''); } },
      { title: 'IP', render: function (a) { return '<span class="info">' + esc(a.ip) + '</span>'; } }
    ])
  });
  del.bind(table);
  table.load();
  function filters() {
    return { q: $('#logSearch').val(), user_id: $('#logUser').val(), module: $('#logModule').val(), act: $('#logAction').val(), from: $('#logFrom').val(), to: $('#logTo').val() };
  }
  var timer;
  $('#logSearch').on('input', function () { clearTimeout(timer); timer = setTimeout(function () { table.set(filters()); }, 250); });
  $('#logUser,#logModule,#logAction,#logFrom,#logTo').on('change', function () { table.set(filters()); });
  $('#logExport').on('click', function () { window.location = ATS.url('ajax/activity.php?' + $.param($.extend(filters(), { action: 'export', sort: table.state.sort, dir: table.state.dir }))); });
})(jQuery);

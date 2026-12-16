/* Email log: status of every email (sent / failed / not sent). */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc;
  var cls = { sent: 'success', failed: 'danger', skipped: 'warning', logged: 'warning' };
  // v1.9.38: tick boxes, row Delete icon and "Delete selected" for administrators only
  var del = ATS.logDelete({ url: 'ajax/email-log.php', one: 'email log entry', many: 'email log entries',
    label: function (m) { return 'the "' + (m.event_label || 'email') + '" email to ' + (m.recipient_name || m.recipient_email || 'unknown') + ' (' + ATS.fmtDate(m.created_at, true) + ')'; } });
  var table = new ATS.DataTable({
    el: '#listTable', url: 'ajax/email-log.php', params: { action: 'list' }, empty: 'No emails have been logged yet.', zero: 'No emails match these filters.', // v1.9.20
    onClear: function () { $('#mailSearch,#mailStatus,#mailEvent,#mailFrom,#mailTo').val(''); table.clearFilters(); },
    onLoad: function () { del.sync(); },
    columns: del.columns([
      { title: 'When', sort: 'created', render: function (m) { return ATS.fmtDate(m.created_at, true); } },
      { title: 'Status', sort: 'status', render: function (m) { return '<span class="tag ' + (cls[m.status] || '') + '">' + esc(m.status_label) + '</span>'; } },
      { title: 'Email', sort: 'event', render: function (m) { return '<b>' + esc(m.event_label) + '</b><br><span class="info">' + esc(m.subject || '—') + '</span>'; } },
      { title: 'Requirement', sort: 'requirement', render: function (m) {
        return m.req_code ? '<a href="' + ATS.url('modules/requirements/index.php?view=' + m.record_id) + '">' + esc(m.req_code) + '</a><br><span class="info">' + esc(m.req_title) + '</span>' : '<span class="muted">—</span>';
      } },
      { title: 'To', sort: 'recipient', render: function (m) { return esc(m.recipient_name || '—') + (m.recipient_email ? '<br><span class="info">' + esc(m.recipient_email) + '</span>' : ''); } },
      { title: 'Reason / details', render: function (m) { return '<span class="' + (m.status === 'failed' ? 'danger' : 'info') + '">' + esc(m.reason) + '</span>' + (m.triggered_by_name ? '<br><span class="info">By ' + esc(m.triggered_by_name) + ' · ' + esc(m.mail_mode) + '</span>' : ''); } }
    ])
  });
  del.bind(table);
  // Update the summary cards after each load
  $(document).ajaxSuccess(function (e, xhr, opts) {
    if (opts.url.indexOf('ajax/email-log.php') === -1) return;
    var d = xhr.responseJSON || {}, c = d.counts || {};
    if (!d.counts) return; // v1.9.38: a delete reply has no counts (the reload that follows updates the cards)
    var notSent = (c.skipped || 0) + (c.logged || 0);
    $('[data-count=all]').text((c.sent || 0) + (c.failed || 0) + notSent);
    $('[data-count=sent]').text(c.sent || 0);
    $('[data-count=failed]').text(c.failed || 0);
    $('[data-count=not_sent]').text(notSent);
  });
  table.load();
  function filters() {
    return { q: $('#mailSearch').val(), status: $('#mailStatus').val(), event: $('#mailEvent').val(), from: $('#mailFrom').val(), to: $('#mailTo').val() };
  }
  var timer;
  $('#mailSearch').on('input', function () { clearTimeout(timer); timer = setTimeout(function () { table.set(filters()); }, 250); });
  $('#mailStatus,#mailEvent,#mailFrom,#mailTo').on('change', function () { table.set(filters()); });
  $('#mailCards').on('click', '.card', function () { $('#mailStatus').val($(this).data('status')); table.set(filters()); });
  $('#mailExport').on('click', function () { window.location = ATS.url('ajax/email-log.php?' + $.param($.extend(filters(), { action: 'export', sort: table.state.sort, dir: table.state.dir }))); });
})(jQuery);

/* Reports page (v1.8.0): period picker, funnel cards, charts and tables. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, cfg = ATS.config || {}, charts = {}, last = null, ageDT = null;
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };

  function preset(v) {
    var t = new Date(), f = new Date(t);
    if (v === 'this_month') f = new Date(t.getFullYear(), t.getMonth(), 1);
    else if (v === 'last_month') { f = new Date(t.getFullYear(), t.getMonth() - 1, 1); t = new Date(t.getFullYear(), t.getMonth(), 0); }
    else if (v === 'this_year') f = new Date(t.getFullYear(), 0, 1);
    else f.setDate(f.getDate() - (+v - 1));
    $('#repFrom').val(ymd(f)); $('#repTo').val(ymd(t));
  }
  function pct(n) { return '<span class="rate">' + esc(n) + '%</span>'; }
  function funnelTable(rows, first, opts) {
    opts = opts || {};
    if (!rows.length) return '<p class="muted">No submissions in this period.</p>';
    var max = Math.max.apply(null, rows.map(function (r) { return r.submitted; })) || 1;
    return '<div class="tablewrap"><table class="report-table"><thead><tr><th>' + esc(first) + '</th>' + (opts.reqs ? '<th>Requirements</th>' : '') +
      '<th>Submitted</th><th>Interviewed</th><th>Selected</th><th>Joined</th><th>Rejected</th><th>Interview %</th><th>Selection %</th><th>Join %</th></tr></thead><tbody>' +
      rows.map(function (r) {
        return '<tr><td><b>' + esc(r.name || r.label) + '</b><div class="bar"><span style="width:' + Math.round(r.submitted * 100 / max) + '%"></span></div></td>' +
          (opts.reqs ? '<td>' + esc(r.requirements) + '</td>' : '') +
          '<td>' + r.submitted + '</td><td>' + r.interviewed + '</td><td>' + r.selected + '</td><td><b>' + r.joined + '</b></td><td>' + r.rejected + '</td>' +
          '<td>' + pct(r.interview_rate) + '</td><td>' + pct(r.selection_rate) + '</td><td>' + pct(r.join_rate) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
  }
  function draw(id, type, labels, sets) {
    var el = document.getElementById(id);
    if (!el || !window.Chart) return;
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(el, {
      type: type, data: { labels: labels, datasets: sets },
      options: { maintainAspectRatio: false, plugins: { legend: { display: sets.length > 1, position: 'bottom', labels: { boxWidth: 12 } } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0, color: '#6e7c92' }, grid: { color: '#eef2f7' } }, x: { ticks: { color: '#6e7c92' }, grid: { display: false } } } }
    });
  }
  /* v1.9.41: Open Requirements as a DataTable, 5 rows per page, server order kept
     (no submissions first, then oldest). Columns stay sortable on click. */
  function renderAgeing(rows) {
    if (ageDT) { ageDT.destroy(); ageDT = null; }
    if (!rows.length) { $('#repAgeing').html('<p class="muted">No active requirements.</p>'); return; }
    $('#repAgeing').html('<div class="tablewrap"><table class="report-table ats-dt" id="ageTable"><thead><tr><th>Requirement</th><th>Client</th><th>Age</th><th>Submissions</th><th>At interview or later</th><th>Last submission</th><th></th></tr></thead><tbody>' +
      rows.map(function (r) {
        return '<tr><td><b>' + esc(r.req_code) + '</b><br><span class="info">' + esc(r.title) + '</span></td><td>' + esc(r.client_name) + '</td>' +
          '<td data-order="' + (+r.age_days || 0) + '"' + (+r.age_days > 30 ? ' class="danger"' : '') + '>' + esc(r.age_days) + ' days</td>' +
          '<td data-order="' + (+r.submissions || 0) + '">' + (+r.submissions ? esc(r.submissions) : '<span class="danger">0</span>') + '</td>' +
          '<td data-order="' + (+r.in_interview || 0) + '">' + esc(r.in_interview) + '</td>' +
          '<td data-order="' + esc(r.last_submission || '') + '">' + (r.last_submission ? ATS.fmtDate(r.last_submission) : '<span class="muted">—</span>') + '</td>' +
          '<td class="actions-cell">' + ATS.iconLink('pipeline', 'Pipeline board of this requirement', ATS.url('modules/submissions/board.php?requirement=' + r.id)) + '</td></tr>';
      }).join('') + '</tbody></table></div>');
    if (!window.DataTable) return;
    ageDT = new DataTable('#ageTable', {
      pageLength: 5, lengthMenu: [5, 10, 25, 50], order: [], autoWidth: false,
      columnDefs: [{ targets: -1, orderable: false, searchable: false }],
      language: { search: '', searchPlaceholder: 'Search requirements…', lengthMenu: '_MENU_ per page',
        info: '_START_–_END_ of _TOTAL_', infoEmpty: 'No matching requirements', infoFiltered: '(filtered from _MAX_)', zeroRecords: 'No matching requirements' }
    });
  }
  function render(d) {
    last = d;
    var t = d.totals, rq = d.requirements, iv = d.interviews;
    $('#repNote').text(ATS.fmtDate(d.from) + ' – ' + ATS.fmtDate(d.to) + (d.scope > 0 ? ' · ' + (cfg.team ? '' : 'your records only') : ''));
    var card = function (label, val, sub) { return '<div class="card"><span class="muted">' + esc(label) + '</span><strong>' + esc(val) + '</strong>' + (sub ? '<span class="info">' + sub + '</span>' : '') + '</div>'; };
    $('#repCards').html(card('Submitted', t.submitted, '') + card('Interviewed', t.interviewed, pct(t.interview_rate) + ' of submitted') +
      card('Selected', t.selected, pct(t.selection_rate) + ' of submitted') + card('Joined', t.joined, pct(t.join_rate) + ' of submitted'));
    draw('funnelChart', 'bar', ['Submitted', 'Interviewed', 'Selected', 'Joined', 'Rejected'],
      [{ data: [t.submitted, t.interviewed, t.selected, t.joined, t.rejected], backgroundColor: ['#1758ba', '#3b7dd8', '#2f9e66', '#187344', '#c2534d'], borderRadius: 6, maxBarThickness: 48 }]);
    draw('monthChart', 'bar', d.months.map(function (m) { return m.label; }), [
      { label: 'Submitted', data: d.months.map(function (m) { return m.submitted; }), backgroundColor: '#1758ba', borderRadius: 4, maxBarThickness: 28 },
      { label: 'Interviewed', data: d.months.map(function (m) { return m.interviewed; }), backgroundColor: '#8fb4e8', borderRadius: 4, maxBarThickness: 28 },
      { label: 'Joined', data: d.months.map(function (m) { return m.joined; }), backgroundColor: '#2f9e66', borderRadius: 4, maxBarThickness: 28 }]);
    $('#recTitle').text(cfg.team ? 'Recruiter Performance' : 'My Performance');
    $('#repRecruiters').html(funnelTable(d.recruiters, 'Recruiter', { reqs: true }));
    $('#repClients').html(funnelTable(d.clients, 'Submitted to', { reqs: true }));
    var days = function (v) { return v == null ? '—' : v + ' day' + (+v === 1 ? '' : 's'); };
    $('#repSpeed').html('<dl class="kv">' +
      '<dt>New requirements</dt><dd>' + rq.created + '</dd>' +
      '<dt>Average time to first submission</dt><dd><b>' + days(rq.avg_days_to_submit) + '</b> <span class="info">(' + rq.with_submission + ' of ' + rq.created + ' requirements have a submission)</span></dd>' +
      '<dt>Average time to fill</dt><dd><b>' + days(rq.avg_days_to_fill) + '</b> <span class="info">(requirement created → first Selected / Joined; ' + rq.filled + ' filled)</span></dd></dl>');
    var res = iv.results || {};
    $('#repInterviews').html(iv.total ? '<dl class="kv"><dt>Interviews</dt><dd><b>' + iv.total + '</b></dd><dt>Completed</dt><dd>' + iv.completed + '</dd>' +
      '<dt>Still scheduled</dt><dd>' + iv.scheduled + '</dd><dt>Cancelled / no show</dt><dd>' + iv.cancelled + ' / ' + iv.no_show + '</dd>' +
      '<dt>Results</dt><dd>' + (Object.keys(res).length ? Object.keys(res).map(function (k) { return ATS.ivResultTag(k) + ' ' + res[k]; }).join(' &nbsp; ') : '<span class="muted">none recorded</span>') + '</dd></dl>'
      : '<p class="muted">No interviews in this period.</p>');
    renderAgeing(d.ageing);
    if (cfg.canExport) {
      $('[data-export]').each(function () {
        $(this).html('<a class="secondary btnlink" href="' + esc(ATS.url('ajax/reports.php?' + $.param({ action: 'export', section: $(this).data('export'), from: d.from, to: d.to }))) + '">Export CSV</a>');
      });
    }
  }
  function load() {
    $('#reports .panel').addClass('loading');
    ATS.get('ajax/reports.php', { action: 'data', from: $('#repFrom').val(), to: $('#repTo').val() }).done(render)
      .always(function () { $('#reports .panel').removeClass('loading'); });
  }
  $(function () {
    preset('90');
    $('#repFrom,#repTo').on('change', function () { $('#repPreset').val(''); load(); });
    $('#repPreset').on('change', function () { if (this.value) { preset(this.value); load(); } });
    load();
  });
})(jQuery);

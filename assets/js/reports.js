/* Reports page (v1.8.0; v1.9.42 one-screen "trending" layout): period bar, KPI cards with trend chips
   and monthly sparklines, funnel bars, month chart, speed / interviews tabs and the Recruiters / Clients /
   Open Requirements tables in tabs (DataTables, 5 rows per page, server order kept). */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, cfg = ATS.config || {}, charts = {}, last = null, grids = {};
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  var num = function (v) { return Number(v || 0).toLocaleString('en-IN'); };

  function preset(v) {
    var t = new Date(), f = new Date(t);
    if (v === 'this_month') f = new Date(t.getFullYear(), t.getMonth(), 1);
    else if (v === 'last_month') { f = new Date(t.getFullYear(), t.getMonth() - 1, 1); t = new Date(t.getFullYear(), t.getMonth(), 0); }
    else if (v === 'this_year') f = new Date(t.getFullYear(), 0, 1);
    else f.setDate(f.getDate() - (+v - 1));
    $('#repFrom').val(ymd(f)); $('#repTo').val(ymd(t));
  }
  function pct(n) { return '<span class="rate">' + esc(n) + '%</span>'; }
  function empty(msg) { return '<p class="muted dash-empty">' + msg + '</p>'; }
  function chip(cur, prev) {
    var diff = cur - prev, p = prev ? Math.round(diff / prev * 100) : null, dir = diff > 0 ? 'up' : diff < 0 ? 'down' : 'flat';
    return '<span class="chip ' + dir + '">' + (dir === 'up' ? '▲' : dir === 'down' ? '▼' : '■') + ' ' + (p === null ? (cur ? 'New' : '0%') : Math.abs(p) + '%') + '</span>';
  }

  /** KPI card: number, change vs the previous period of the same length, sparkline per month. */
  function kpi(key, d) {
    var t = d.totals, pv = d.prev || {}, cur = +t[key] || 0, prev = +pv[key] || 0;
    var rate = { interviewed: t.interview_rate, selected: t.selection_rate, joined: t.join_rate }[key];
    $('[data-stat="' + key + '"]').text(num(cur));
    $('[data-chip="' + key + '"]').html(chip(cur, prev)).attr('title', 'Previous ' + d.days + ' days (' + ATS.fmtDate(pv.from) + ' – ' + ATS.fmtDate(pv.to) + '): ' + prev);
    $('[data-trend="' + key + '"]').html(rate == null ? 'vs <b>' + num(prev) + '</b> in previous period' : '<b>' + esc(rate) + '%</b> of submitted')
      .attr('title', (rate == null ? '' : rate + '% of submitted; ') + prev + ' in the previous ' + d.days + ' days');
    var s = (d.months || []).map(function (m) { return +m[key] || 0; }), n = s.length, max = Math.max.apply(null, s.concat([1])), $sp = $('[data-spark="' + key + '"]');
    if (n < 2) { $sp.empty(); return; }
    var pts = s.map(function (v, i) { return (i / (n - 1) * 100).toFixed(1) + ',' + (33 - v / max * 28).toFixed(1); });
    $sp.html('<polygon class="sp-area" points="0,36 ' + pts.join(' ') + ' 100,36"/><polyline class="sp-line" points="' + pts.join(' ') + '"/>')
      .attr('aria-label', 'Per month: ' + s.join(', '));
  }

  /** Funnel as bars: each stage with its share of submitted. */
  function funnel(t) {
    var rows = [['Submitted', t.submitted, ''], ['Interviewed', t.interviewed, ''], ['Selected', t.selected, 'good'], ['Joined', t.joined, 'good'], ['Rejected', t.rejected, 'mute']];
    var max = Math.max(t.submitted, 1);
    $('#funnelMeta').html('Join rate <b>' + esc(t.join_rate) + '%</b>');
    $('#repFunnel').html(t.submitted ? '<ul class="pipe">' + rows.map(function (r) {
      var share = Math.round(r[1] * 100 / max);
      return '<li class="' + r[2] + '" title="' + r[0] + ': ' + r[1] + ' (' + share + '% of submitted)"><span class="pipe-l">' + r[0] + '</span>' +
        '<span class="pipe-bar"><i style="width:' + (r[1] / max * 100).toFixed(1) + '%"></i></span><span class="pipe-n"><b>' + num(r[1]) + '</b> <small>' + share + '%</small></span></li>';
    }).join('') + '</ul>' : empty('No submissions in this period.'));
  }

  function monthChart(months) {
    var el = document.getElementById('monthChart');
    var tot = months.reduce(function (a, m) { return a + m.submitted; }, 0);
    $('#monthMeta').html(months.length ? '<b>' + months.length + '</b> month' + (months.length === 1 ? '' : 's') + ' · avg <b>' + Math.round(tot / months.length) + '</b>/month' : '');
    if (!el || !window.Chart) return;
    if (charts.m) charts.m.destroy();
    var ctx = el.getContext('2d'), grad = ctx.createLinearGradient(0, 0, 0, el.parentNode.clientHeight || 220);
    grad.addColorStop(0, 'rgba(23,88,186,.26)'); grad.addColorStop(1, 'rgba(23,88,186,0)');
    var line = function (label, key, color, fill) {
      return { label: label, data: months.map(function (m) { return m[key]; }), borderColor: color, backgroundColor: fill || color, fill: !!fill, tension: .35, borderWidth: 2,
        pointRadius: months.length > 12 ? 0 : 3, pointHoverRadius: 5, pointBackgroundColor: '#fff', pointBorderColor: color, pointBorderWidth: 2 };
    };
    charts.m = new Chart(el, {
      type: 'line',
      data: { labels: months.map(function (m) { return m.label; }), datasets: [line('Submitted', 'submitted', '#1758ba', grad), line('Interviewed', 'interviewed', '#0f8a8a'), line('Joined', 'joined', '#c26a06')] },
      options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: (el.parentNode.clientHeight || 240) > 170, position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, color: '#61718a', font: { size: 11 } } },
          tooltip: { backgroundColor: '#10233e', padding: 10 } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0, color: '#6e7c92', maxTicksLimit: 5 }, grid: { color: '#eef2f7' }, border: { display: false } },
                  x: { ticks: { color: '#6e7c92', maxRotation: 0, autoSkipPadding: 8, callback: function (v) { return String(this.getLabelForValue(v)).replace(/ \d{2}(\d{2})$/, " '$1"); } }, grid: { display: false }, border: { display: false } } } }
    });
  }

  function tile(label, val, sub, cls) { return '<div class="rep-tile' + (cls ? ' ' + cls : '') + '"' + (sub ? ' title="' + esc(String(sub).replace(/<[^>]+>/g, '')) + '"' : '') + '><span>' + esc(label) + (sub ? '<small>' + sub + '</small>' : '') + '</span><b>' + val + '</b></div>'; }

  function speed(rq) {
    var days = function (v) { return v == null ? '—' : esc(v) + '<i> day' + (+v === 1 ? '' : 's') + '</i>'; };
    $('#repSpeed').html('<div class="rep-tiles">' +
      tile('New requirements', num(rq.created), 'created in the period') +
      tile('Avg. time to first submission', days(rq.avg_days_to_submit), esc(rq.with_submission) + ' of ' + esc(rq.created) + ' have a submission') +
      tile('Avg. time to fill', days(rq.avg_days_to_fill), 'to first Selected / Joined · ' + esc(rq.filled) + ' filled') + '</div>');
  }
  function interviews(iv) {
    var res = iv.results || {};
    $('#cntIv').text(iv.total || 0);
    $('#repInterviews').html(iv.total ? '<div class="rep-tiles four">' + tile('Interviews', num(iv.total)) + tile('Completed', num(iv.completed), '', 'good') +
      tile('Still scheduled', num(iv.scheduled)) + tile('Cancelled / no show', num(iv.cancelled) + ' / ' + num(iv.no_show), '', 'mute') + '</div>' +
      '<div class="rep-results"><span class="info">Results</span> ' + (Object.keys(res).length ? Object.keys(res).map(function (k) { return ATS.ivResultTag(k) + ' <b>' + res[k] + '</b>'; }).join(' &nbsp; ') : '<span class="muted">none recorded</span>') + '</div>'
      : empty('No interviews in this period.'));
  }

  /** A table in a tab, as a DataTable: 5 rows per page, the server's order kept until a header is clicked. */
  function grid(id, html, count, noun) {
    if (grids[id]) { grids[id].destroy(); delete grids[id]; }
    if (!count) { $('#' + id).html(html); return; }
    $('#' + id).html('<div class="tablewrap">' + html + '</div>');
    if (!window.DataTable) return;
    grids[id] = new DataTable('#' + id + ' table', {
      pageLength: 5, lengthMenu: [5, 10, 25, 50], order: [], autoWidth: false,
      columnDefs: [{ targets: 'no-sort', orderable: false, searchable: false }],
      layout: { topStart: null, topEnd: null, bottomStart: ['search', 'info'], bottomEnd: 'paging' },
      language: { search: '', searchPlaceholder: 'Search ' + noun + '…', lengthMenu: '_MENU_ per page', info: '_START_–_END_ of _TOTAL_',
        infoEmpty: 'No matching ' + noun, infoFiltered: '(filtered from _MAX_)', zeroRecords: 'No matching ' + noun }
    });
  }
  /** Show as many rows as the box has room for on a desktop screen (at most 5, at least 3); scrolls inside below that. */
  function fit(id) {
    var dt = grids[id], $pane = $('#' + id);
    if (!dt || $pane.prop('hidden')) return;
    var body = $pane.closest('.dp-body')[0], want = 5;
    if (window.innerWidth >= 1100 && window.innerHeight >= 620) {
      var rowH = $pane.find('tbody tr:first').outerHeight() || 38, other = $pane.find('.dt-container').outerHeight() - $pane.find('tbody').outerHeight();
      want = Math.max(3, Math.min(5, Math.floor((body.clientHeight - other) / rowH)));
    }
    if (dt.page.len() !== want) dt.page.len(want).draw(false);
  }
  var fitTimer;
  $(window).on('resize', function () { clearTimeout(fitTimer); fitTimer = setTimeout(function () { Object.keys(grids).forEach(fit); }, 150); });
  function o(v) { return ' data-order="' + esc(v == null ? '' : v) + '"'; }
  /** Recruiter / client funnel: count with its rate under it, so all of it fits next to the charts. */
  function funnelTable(rows, first) {
    if (!rows.length) return empty('No submissions in this period.');
    var c = function (n, rate, bold) { return '<td' + o(n) + '>' + (bold ? '<b>' + n + '</b>' : n) + (rate == null ? '' : '<small class="rate-sub">' + esc(rate) + '%</small>') + '</td>'; };
    return '<table class="report-table ats-dt rep-funnel-table"><thead><tr><th>' + esc(first) + '</th><th>Requirements</th><th>Submitted</th>' +
      '<th title="Count and % of submitted">Interviewed</th><th title="Count and % of submitted">Selected</th><th title="Count and % of submitted">Joined</th><th>Rejected</th></tr></thead><tbody>' +
      rows.map(function (r) {
        return '<tr><td><b>' + esc(r.name || r.label) + '</b></td><td' + o(+r.requirements) + '>' + esc(r.requirements) + '</td>' + c(r.submitted) +
          c(r.interviewed, r.interview_rate) + c(r.selected, r.selection_rate) + c(r.joined, r.join_rate, true) + c(r.rejected) + '</tr>';
      }).join('') + '</tbody></table>';
  }
  function ageingTable(rows) {
    if (!rows.length) return empty('No active requirements.');
    return '<table class="report-table ats-dt"><thead><tr><th>Requirement</th><th>Client</th><th>Age</th><th>Submissions</th><th title="At interview or later">Interview+</th><th>Last submission</th><th class="no-sort"></th></tr></thead><tbody>' +
      rows.map(function (r) {
        return '<tr><td class="rep-req" title="' + esc(r.req_code + ' · ' + r.title) + '"><b>' + esc(r.req_code) + '</b> <span class="info">' + esc(r.title) + '</span></td><td>' + esc(r.client_name) + '</td>' +
          '<td' + o(+r.age_days || 0) + (+r.age_days > 30 ? ' class="danger"' : '') + '>' + esc(r.age_days) + ' days</td>' +
          '<td' + o(+r.submissions || 0) + '>' + (+r.submissions ? esc(r.submissions) : '<span class="danger">0</span>') + '</td>' +
          '<td' + o(+r.in_interview || 0) + '>' + esc(r.in_interview) + '</td>' +
          '<td' + o(r.last_submission || '') + '>' + (r.last_submission ? ATS.fmtDate(r.last_submission) : '<span class="muted">—</span>') + '</td>' +
          '<td class="actions-cell">' + ATS.iconLink('pipeline', 'Pipeline board of this requirement', ATS.url('modules/submissions/board.php?requirement=' + r.id)) + '</td></tr>';
      }).join('') + '</tbody></table>';
  }

  function exportLink(section) {
    if (!cfg.canExport || !last) return '';
    return '<a class="secondary btnlink rep-export" title="Export CSV" href="' + esc(ATS.url('ajax/reports.php?' + $.param({ action: 'export', section: section, from: last.from, to: last.to }))) + '">' +
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>CSV</a>';
  }
  function syncExport() {
    var sec = $('#reports .a-tables .dtab-pane:not([hidden])').data('section') || 'recruiters';
    $('#tableExport').html(exportLink(sec));
  }

  function render(d) {
    last = d;
    $('#repNote').text(d.days + ' days' + (d.scope > 0 && !cfg.team ? ' · your records only' : '')).attr('title', ATS.fmtDate(d.from) + ' – ' + ATS.fmtDate(d.to));
    ['submitted', 'interviewed', 'selected', 'joined'].forEach(function (k) { kpi(k, d); });
    funnel(d.totals);
    monthChart(d.months || []);
    speed(d.requirements);
    interviews(d.interviews);
    $('#cntRec').text(d.recruiters.length); $('#cntCli').text(d.clients.length); $('#cntAge').text(d.ageing.length);
    grid('repRecruiters', funnelTable(d.recruiters, 'Recruiter'), d.recruiters.length, 'recruiters');
    grid('repClients', funnelTable(d.clients, 'Submitted to'), d.clients.length, 'clients');
    grid('repAgeing', ageingTable(d.ageing), d.ageing.length, 'requirements');
    Object.keys(grids).forEach(fit);
    $('[data-export="months"]').html(exportLink('months'));
    syncExport();
  }
  function load() {
    $('#reports .panel, #reports .kpis').addClass('loading');
    ATS.get('ajax/reports.php', { action: 'data', from: $('#repFrom').val(), to: $('#repTo').val() }).done(render)
      .always(function () { $('#reports .panel, #reports .kpis').removeClass('loading'); });
  }

  /** Tabs inside a panel. */
  $(document).on('click', '#reports .dp .dtabs [data-tab]', function () {
    var $b = $(this), $p = $b.closest('.dp');
    $b.addClass('on').attr('aria-selected', 'true').siblings().removeClass('on').attr('aria-selected', 'false');
    $p.find('.dtab-pane').prop('hidden', true);
    $('#' + $b.data('tab')).prop('hidden', false);
    if ($p.hasClass('a-month')) { $('#monthMeta').prop('hidden', $b.data('tab') !== 'repMonth'); $('#funnelMeta').prop('hidden', $b.data('tab') !== 'repFunnel'); $('[data-export="months"]').prop('hidden', $b.data('tab') !== 'repMonth'); }
    if ($p.hasClass('a-tables')) { syncExport(); if (grids[$b.data('tab')]) { grids[$b.data('tab')].columns.adjust(); fit($b.data('tab')); } }
  });

  $(function () {
    preset('90');
    $('#repFrom,#repTo').on('change', function () { $('.rep-presets button').removeClass('on'); load(); });
    $('.rep-presets').on('click', 'button', function () {
      $(this).addClass('on').siblings().removeClass('on');
      preset(String($(this).data('preset'))); load();
    });
    load();
  });
})(jQuery);

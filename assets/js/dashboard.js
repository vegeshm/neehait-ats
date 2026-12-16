/* Dashboard (v1.9.39 one-screen layout): KPI cards with trend + sparkline, submissions trend chart,
   pipeline bars, today's work (interviews / to contact / follow-ups) in tabs, records in tabs, recent activity. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, charts = {};
  var cfg = ATS.config || {};
  var MUTED = { 'Rejected': 1, 'On Hold': 1 };

  function loadStats() {
    ATS.get('ajax/dashboard.php').done(function (d) {
      $.each(d.stats, function (k, v) { $('[data-stat="' + k + '"]').text(v == null ? '—' : Number(v).toLocaleString('en-IN')); });
      $.each(d.trends || {}, function (k, t) { drawTrend(k, t); });
      if (d.pipeline && d.pipeline.length) drawPipeline(d.pipeline);
      if (window.Chart && d.monthly && d.monthly.length) drawMonthly(d.monthly);

      // Follow-ups due in the next 7 days (or overdue)
      var todayIso = new Date().toISOString().slice(0, 10);
      $('#cntFu').text(d.followups.length);
      $('#followups').html(d.followups.length ? '<ul class="timeline">' + d.followups.map(function (f) {
        var overdue = f.followup_date < todayIso;
        return '<li class="dash-item"><div><b>' + subLink(f.id, f.candidate_name) + '</b> · ' + esc(f.req_code) + ' · ' + ATS.statusTag(f.status) +
          '<br><span class="info' + (overdue ? ' danger' : '') + '">' + (overdue ? 'Overdue since ' : 'Due ') + ATS.fmtDate(f.followup_date) + '</span></div>' +
          ATS.contactButtons({ id: f.candidate_id, name: f.candidate_name, phone: f.candidate_phone, email: f.candidate_email, role: f.requirement_title }) + '</li>';
      }).join('') + '</ul>' : empty('No follow-ups due in the next 7 days.'));

      // Upcoming interviews (+ past ones still waiting for feedback)
      var iv = d.interviews || [], aw = d.awaiting_feedback || [];
      $('#cntIv').text(iv.length + aw.length).toggleClass('alert', aw.length > 0);
      $('#interviews').html((iv.length ? '<ul class="timeline">' + iv.map(function (i) {
        var dt = new Date(String(i.scheduled_at).replace(' ', 'T')), today = dt.toDateString() === new Date().toDateString();
        return '<li class="dash-item"><div><b>' + subLink(i.submission_id, i.candidate_name) + '</b> · ' + esc(i.round) + ' · ' + esc(i.req_code) +
          '<br><span class="info' + (today ? ' iv-today' : '') + '">' + (today ? 'Today, ' + dt.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) : ATS.fmtDate(i.scheduled_at, true)) +
          ' · ' + esc(i.mode) + ' · ' + esc(i.client_name) + (ATS.seesAll && i.recruiter_name ? ' · ' + esc(i.recruiter_name) : '') + '</span></div>' +
          ATS.contactButtons({ id: i.candidate_id, name: i.candidate_name, phone: i.candidate_phone, email: i.candidate_email, role: i.requirement_title }) + '</li>';
      }).join('') + '</ul>' : empty('No interviews scheduled in the next 7 days.')) +
        (aw.length ? '<h4 class="dash-sub">Waiting for feedback</h4><ul class="timeline">' + aw.map(function (i) {
          return '<li><b>' + subLink(i.submission_id, i.candidate_name) + '</b> · ' + esc(i.round) + ' · ' + esc(i.req_code) +
            '<br><span class="info danger">Interview was ' + ATS.fmtDate(i.scheduled_at, true) + ' · record the result</span></li>';
        }).join('') + '</ul>' : ''));

      // Candidates nobody has contacted for N days
      var tc = d.to_contact || { rows: [], total: 0, days: 5 };
      $('#cntTc').text(tc.total || tc.rows.length);
      $('#toContactAll').attr('href', ATS.url('modules/candidates/index.php?contact=' + tc.days)).prop('hidden', !(tc.total > tc.rows.length)).data('more', tc.total > tc.rows.length);
      $('#toContact').html(tc.rows.length ? '<p class="info dash-note">Not contacted for ' + esc(tc.days) + ' days or more.</p><ul class="timeline">' + tc.rows.map(function (c) {
        return '<li class="dash-item"><div><b>' + candLink(c.id, c.full_name) + '</b> · ' + (c.req_code ? esc(c.req_code) + ' · ' : '') + ATS.statusTag(c.status) +
          '<br><span class="info" data-lastc="' + esc(c.id) + '">' + (c.last_contacted_at ? ATS.lastContact(c.last_contacted_at, c.last_contact_channel, '') : '<span class="danger">Never contacted</span> · added ' + ATS.fmtDate(c.created_at)) + '</span></div>' +
          ATS.contactButtons({ id: c.id, name: c.full_name, phone: c.phone, email: c.email, role: c.requirement_title }) + '</li>';
      }).join('') + '</ul>' : empty('Everyone has been contacted in the last ' + esc(tc.days) + ' days.'));
      syncAgendaFoot();

      $('#activity').html(d.activity.length ? '<ul class="act-list">' + d.activity.map(function (a) {
        return '<li class="act-' + esc(a.module) + '"><span class="act-dot" aria-hidden="true"></span><div>' + esc(a.description) +
          '<span class="info">' + ago(a.created_at) + ' · ' + esc(a.full_name || 'system') + '</span></div></li>';
      }).join('') + '</ul>' : empty('No recent activity yet.'));
    });
  }

  function empty(msg) { return '<p class="muted dash-empty">' + msg + '</p>'; }
  function subLink(id, name) { return '<a href="' + esc(ATS.url('modules/submissions/index.php?view=' + id)) + '">' + esc(name) + '</a>'; }
  function candLink(id, name) { return '<a href="' + esc(ATS.url('modules/candidates/index.php?view=' + id)) + '">' + esc(name) + '</a>'; }

  /** "5 min ago", "3 h ago", "Yesterday", else the date (full date and time on mouse over). */
  function ago(s) {
    var d = new Date(String(s).replace(' ', 'T')), m = Math.round((Date.now() - d) / 6e4), full = ATS.fmtDate(s, true), txt;
    if (isNaN(m)) return esc(s);
    if (m < 1) txt = 'Just now';
    else if (m < 60) txt = m + ' min ago';
    else if (m < 1440 && d.toDateString() === new Date().toDateString()) txt = Math.round(m / 60) + ' h ago';
    else if (m < 2880) txt = 'Yesterday';
    else txt = ATS.fmtDate(s);
    return '<span title="' + esc(full) + '">' + txt + '</span>';
  }

  /** Card trend: last 30 days vs the 30 days before, plus an 8-week sparkline. */
  function drawTrend(key, t) {
    var $t = $('[data-trend="' + key + '"]'), what = $t.data('what') || 'new';
    var diff = t.cur - t.prev, pct = t.prev ? Math.round(diff / t.prev * 100) : null;
    var dir = diff > 0 ? 'up' : diff < 0 ? 'down' : 'flat';
    var arrow = dir === 'up' ? '▲' : dir === 'down' ? '▼' : '■';
    var chip = '<span class="chip ' + dir + '">' + arrow + ' ' + (pct === null ? (t.cur ? 'New' : '0%') : Math.abs(pct) + '%') + '</span>';
    $('[data-chip="' + key + '"]').html(chip);
    $t.html('<b>' + t.cur + '</b> ' + esc(what) + ' · last 30 days')
      .attr('title', t.cur + ' in the last 30 days, ' + t.prev + ' in the 30 days before');
    var s = t.series || [], max = Math.max.apply(null, s.concat([1])), n = s.length;
    if (n < 2) return;
    var pts = s.map(function (v, i) { return (i / (n - 1) * 100).toFixed(1) + ',' + (33 - v / max * 28).toFixed(1); });
    $('[data-spark="' + key + '"]').html('<polygon class="sp-area" points="0,36 ' + pts.join(' ') + ' 100,36"/><polyline class="sp-line" points="' + pts.join(' ') + '"/>')
      .attr('aria-label', 'Weekly, last 8 weeks: ' + s.join(', '));
  }

  /** Pipeline as horizontal bars, one per status, with share of all submissions. */
  function drawPipeline(rows) {
    var total = rows.reduce(function (a, r) { return a + r.count; }, 0), max = Math.max.apply(null, rows.map(function (r) { return r.count; }).concat([1]));
    var reached = rows.filter(function (r) { return r.status === 'Interview' || r.status === 'Selected' || r.status === 'Joined'; }).reduce(function (a, r) { return a + r.count; }, 0);
    $('#pipeMeta').html('<b>' + total + '</b> total' + (total ? ' · <b>' + Math.round(reached / total * 100) + '%</b> at interview or later' : ''));
    $('#pipeline').html('<ul class="pipe">' + rows.map(function (r) {
      var share = total ? Math.round(r.count / total * 100) : 0;
      return '<li class="' + (MUTED[r.status] ? 'mute' : r.status === 'Selected' || r.status === 'Joined' ? 'good' : '') + '" title="' + esc(r.status) + ': ' + r.count + ' (' + share + '%)">' +
        '<span class="pipe-l">' + esc(r.status) + '</span><span class="pipe-bar"><i style="width:' + (r.count / max * 100).toFixed(1) + '%"></i></span>' +
        '<span class="pipe-n"><b>' + r.count + '</b> <small>' + share + '%</small></span></li>';
    }).join('') + '</ul>');
  }

  /** Submissions per month: area line with this month vs last month in the panel head. */
  function drawMonthly(rows) {
    var labels = rows.map(function (p) { return p.month; }), data = rows.map(function (p) { return p.count; });
    var cur = data[data.length - 1] || 0, prev = data[data.length - 2] || 0, diff = cur - prev;
    var dir = diff > 0 ? 'up' : diff < 0 ? 'down' : 'flat';
    $('#monthMeta').html('This month <b>' + cur + '</b> <span class="chip ' + dir + '">' + (dir === 'up' ? '▲' : dir === 'down' ? '▼' : '■') + ' ' +
      (prev ? Math.abs(Math.round(diff / prev * 100)) + '%' : (cur ? 'New' : '0%')) + '</span> <span class="info">vs last month (' + prev + ')</span>');
    var el = document.getElementById('monthlyChart');
    if (!el) return;
    if (charts.m) { charts.m.data.labels = labels; charts.m.data.datasets[0].data = data; charts.m.update(); return; }
    var ctx = el.getContext('2d'), grad = ctx.createLinearGradient(0, 0, 0, el.parentNode.clientHeight || 220);
    grad.addColorStop(0, 'rgba(23,88,186,.28)'); grad.addColorStop(1, 'rgba(23,88,186,0)');
    charts.m = new Chart(el, {
      type: 'line',
      data: { labels: labels, datasets: [{ data: data, label: 'Submissions', borderColor: '#1758ba', backgroundColor: grad, borderWidth: 2, fill: true, tension: .35,
        pointRadius: 4, pointHoverRadius: 6, pointBackgroundColor: '#fff', pointBorderColor: '#1758ba', pointBorderWidth: 2 }] },
      options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { backgroundColor: '#10233e', padding: 10, displayColors: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0, color: '#6e7c92', maxTicksLimit: 5 }, grid: { color: '#eef2f7' }, border: { display: false } },
                  x: { ticks: { color: '#6e7c92', maxRotation: 0, autoSkipPadding: 8, callback: function (v) { return String(this.getLabelForValue(v)).replace(/ \d{2}(\d{2})$/, " '$1"); } }, grid: { display: false }, border: { display: false } } } }
    });
  }

  /** Tabs inside a panel (Today's work, Records). */
  $(document).on('click', '#dashboard .dtabs [data-tab]', function () {
    var $b = $(this), $p = $b.closest('.dp');
    $b.addClass('on').attr('aria-selected', 'true').siblings().removeClass('on').attr('aria-selected', 'false');
    $p.find('.dtab-pane').prop('hidden', true);
    $('#' + $b.data('tab')).prop('hidden', false);
    if ($p.hasClass('a-table')) { var $a = $('#tableAll'); $a.attr('href', $a.data($b.data('tab') === 'subPane' ? 'sub' : 'req')); }
    if ($p.hasClass('a-agenda')) syncAgendaFoot();
  });
  function syncAgendaFoot() { var $f = $('#toContactAll'); $f.prop('hidden', !($f.data('more') && !$('#toContact').prop('hidden'))); }

  /** Only the key columns fit on the Dashboard; the full list is one click away ("View all"). */
  function pick(cols, titles, narrowDrop) {
    if (window.innerWidth < 1400 && window.innerWidth > 700) titles = titles.filter(function (t) { return narrowDrop.indexOf(t) === -1; });
    return cols.filter(function (c) { return !c.title || titles.indexOf(c.title) !== -1; });
  }

  // greeting + today's date under the page title (the viewer's own clock)
  $(function () {
    var h = new Date().getHours(), $s = $('header.top small').first(), txt = $s.text().replace(/^Welcome back/, h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening');
    $s.text(txt + ' · ' + new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));
  });

  $(function () {
    loadStats();
    if (cfg.requirements && $('#reqTable').length) {
      var t1 = new ATS.DataTable({ el: '#reqTable', url: 'ajax/crud.php', perPage: 5, pager: false,
        params: { module: 'requirements', action: 'list', status: 'Active' },
        columns: pick(ATS.columnsFor('requirements', cfg.requirements), ['Requirement', 'Submit To', 'Recruiters', 'Updated', 'Status'], ['Recruiters']),
        empty: 'No requirements assigned to this view.' });
      ATS.bindRowActions(cfg.requirements, t1, loadStats);
      if (cfg.requirements.canAssign) ATS.get('ajax/crud.php', { module: 'requirements', action: 'lookups' }).done(function (lk) { ATS._users = lk.users; t1.load(); });
      else t1.load();
    }
    if (cfg.submissions && $('#subTable').length) {
      var t2 = new ATS.DataTable({ el: '#subTable', url: 'ajax/crud.php', perPage: 5, pager: false,
        params: { module: 'submissions', action: 'list', sort: 'created', dir: 'desc' },
        columns: pick(ATS.columnsFor('submissions', cfg.submissions), ['Candidate', 'Requirement', 'Submitted To', 'Submitted Date', 'Status', 'Next Follow-up', 'Recruiter'], ['Submitted To', 'Recruiter']),
        empty: 'No submissions recorded yet.' });
      ATS.bindRowActions(cfg.submissions, t2, loadStats);
      t2.load();
    }
  });
})(jQuery);

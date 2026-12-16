/* Dashboard: live counters, charts, priority requirements, recent submissions, follow-ups, activity. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, charts = {};
  var cfg = ATS.config || {};

  function loadStats() {
    ATS.get('ajax/dashboard.php').done(function (d) {
      $.each(d.stats, function (k, v) { $('[data-stat="' + k + '"]').text(v == null ? '—' : v); });
      if (window.Chart && d.pipeline.length) {
        drawChart('pipelineChart', 'bar', d.pipeline.map(function (p) { return p.status; }), d.pipeline.map(function (p) { return p.count; }));
        drawChart('monthlyChart', 'line', d.monthly.map(function (p) { return p.month; }), d.monthly.map(function (p) { return p.count; }));
      }
      $('#followups').html(d.followups.length ? '<ul class="timeline">' + d.followups.map(function (f) {
        var overdue = f.followup_date < new Date().toISOString().slice(0, 10);
        return '<li class="dash-item"><div><b>' + subLink(f.id, f.candidate_name) + '</b> · ' + esc(f.req_code) + ' · ' + ATS.statusTag(f.status) +
          '<br><span class="info' + (overdue ? ' danger' : '') + '">' + (overdue ? 'Overdue since ' : 'Due ') + ATS.fmtDate(f.followup_date) + '</span></div>' +
          ATS.contactButtons({ id: f.candidate_id, name: f.candidate_name, phone: f.candidate_phone, email: f.candidate_email, role: f.requirement_title }) + '</li>';
      }).join('') + '</ul>' : '<p class="muted">No follow-ups due in the next 7 days.</p>');

      // v1.7: upcoming interviews (+ past ones still waiting for feedback)
      var iv = d.interviews || [], aw = d.awaiting_feedback || [];
      $('#interviews').html((iv.length ? '<ul class="timeline">' + iv.map(function (i) {
        var dt = new Date(String(i.scheduled_at).replace(' ', 'T')), today = dt.toDateString() === new Date().toDateString();
        return '<li class="dash-item"><div><b>' + subLink(i.submission_id, i.candidate_name) + '</b> · ' + esc(i.round) + ' · ' + esc(i.req_code) +
          '<br><span class="info' + (today ? ' iv-today' : '') + '">' + (today ? 'Today, ' + dt.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) : ATS.fmtDate(i.scheduled_at, true)) +
          ' · ' + esc(i.mode) + ' · ' + esc(i.client_name) + (ATS.seesAll && i.recruiter_name ? ' · ' + esc(i.recruiter_name) : '') + '</span></div>' +
          ATS.contactButtons({ id: i.candidate_id, name: i.candidate_name, phone: i.candidate_phone, email: i.candidate_email, role: i.requirement_title }) + '</li>';
      }).join('') + '</ul>' : '<p class="muted">No interviews scheduled in the next 7 days.</p>') +
        (aw.length ? '<h4 class="dash-sub">Waiting for feedback</h4><ul class="timeline">' + aw.map(function (i) {
          return '<li><b>' + subLink(i.submission_id, i.candidate_name) + '</b> · ' + esc(i.round) + ' · ' + esc(i.req_code) +
            '<br><span class="info danger">Interview was ' + ATS.fmtDate(i.scheduled_at, true) + ' · record the result</span></li>';
        }).join('') + '</ul>' : ''));

      // v1.7: candidates nobody has contacted for N days
      var tc = d.to_contact || { rows: [], total: 0, days: 5 };
      $('#toContactTitle').text('Candidates to Contact' + (tc.total ? ' (' + tc.total + ')' : ''));
      $('#toContactAll').attr('href', ATS.url('modules/candidates/index.php?contact=' + tc.days)).toggle(tc.total > tc.rows.length);
      $('#toContact').html(tc.rows.length ? '<p class="info" style="margin:-8px 0 6px">Not contacted for ' + esc(tc.days) + ' days or more.</p><ul class="timeline">' + tc.rows.map(function (c) {
        return '<li class="dash-item"><div><b>' + candLink(c.id, c.full_name) + '</b> · ' + (c.req_code ? esc(c.req_code) + ' · ' : '') + ATS.statusTag(c.status) +
          '<br><span class="info" data-lastc="' + esc(c.id) + '">' + (c.last_contacted_at ? ATS.lastContact(c.last_contacted_at, c.last_contact_channel, '') : '<span class="danger">Never contacted</span> · added ' + ATS.fmtDate(c.created_at)) + '</span></div>' +
          ATS.contactButtons({ id: c.id, name: c.full_name, phone: c.phone, email: c.email, role: c.requirement_title }) + '</li>';
      }).join('') + '</ul>' : '<p class="muted">Everyone has been contacted in the last ' + esc(tc.days) + ' days.</p>');
      $('#activity').html(d.activity.length ? '<ul class="timeline">' + d.activity.map(function (a) {
        return '<li>' + esc(a.description) + '<br><span class="info">' + ATS.fmtDate(a.created_at, true) + ' · ' + esc(a.full_name || 'system') + '</span></li>';
      }).join('') + '</ul>' : '<p class="muted">No recent activity yet.</p>');
    });
  }

  function subLink(id, name) { return '<a href="' + esc(ATS.url('modules/submissions/index.php?view=' + id)) + '">' + esc(name) + '</a>'; }
  function candLink(id, name) { return '<a href="' + esc(ATS.url('modules/candidates/index.php?view=' + id)) + '">' + esc(name) + '</a>'; }

  function drawChart(id, type, labels, data) {
    var el = document.getElementById(id);
    if (!el) return;
    if (charts[id]) { charts[id].data.labels = labels; charts[id].data.datasets[0].data = data; charts[id].update(); return; }
    charts[id] = new Chart(el, {
      type: type,
      data: { labels: labels, datasets: [{ data: data, label: 'Submissions', backgroundColor: type === 'bar' ? '#1758ba' : 'rgba(23,88,186,.12)',
        borderColor: '#1758ba', borderWidth: type === 'bar' ? 0 : 2, borderRadius: 6, fill: type === 'line', tension: .3, pointRadius: 3, maxBarThickness: 38 }] },
      options: { maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0, color: '#6e7c92' }, grid: { color: '#eef2f7' } }, x: { ticks: { color: '#6e7c92' }, grid: { display: false } } } }
    });
  }

  $(function () {
    loadStats();
    var tables = [];
    if (cfg.requirements && $('#reqTable').length) {
      var t1 = new ATS.DataTable({ el: '#reqTable', url: 'ajax/crud.php', perPage: 5,
        params: { module: 'requirements', action: 'list', status: 'Active' },
        columns: ATS.columnsFor('requirements', cfg.requirements), empty: 'No requirements assigned to this view.' });
      ATS.bindRowActions(cfg.requirements, t1, loadStats);
      tables.push(t1);
      if (cfg.requirements.canAssign) ATS.get('ajax/crud.php', { module: 'requirements', action: 'lookups' }).done(function (lk) { ATS._users = lk.users; t1.load(); });
      else t1.load();
    }
    if (cfg.submissions && $('#subTable').length) {
      var t2 = new ATS.DataTable({ el: '#subTable', url: 'ajax/crud.php', perPage: 5, pager: false,
        params: { module: 'submissions', action: 'list', sort: 'created', dir: 'desc' },
        columns: ATS.columnsFor('submissions', cfg.submissions), empty: 'No submissions recorded yet.' });
      ATS.bindRowActions(cfg.submissions, t2, loadStats);
      t2.load();
    }
  });
})(jQuery);

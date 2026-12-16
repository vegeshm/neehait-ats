/* v1.9.7 Activity Report: Daily / Weekly / Monthly per-user counts. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, cfg = ATS.config || {}, state = { period: 'daily', date: '', role: '', user: '' }, last = null, req = null;
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var today = function () { var d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  // Columns shown as cards (team totals) and highlighted in the table
  var CARD = ['candidates', 'contacts', 'submissions', 'interviews', 'selected', 'joined'];

  function readUrl() {
    var q = new URLSearchParams(location.search);
    state.period = ['daily', 'weekly', 'monthly'].indexOf(q.get('period')) !== -1 ? q.get('period') : 'daily';
    state.date = /^\d{4}-\d{2}-\d{2}$/.test(q.get('date') || '') ? q.get('date') : today();
    state.role = q.get('role') || ''; state.user = q.get('user') || '';
  }
  function writeUrl() {
    var q = new URLSearchParams();
    q.set('period', state.period); q.set('date', state.date);
    if (state.role) q.set('role', state.role); if (state.user) q.set('user', state.user);
    history.replaceState(null, '', location.pathname + '?' + q.toString());
  }
  function load() {
    writeUrl();
    // v1.9.20: role="radio" + aria-checked + roving tabindex (only the selected period is in the Tab order)
    $('#actPeriod .seg-btn').removeClass('on').attr({ 'aria-checked': 'false', tabindex: '-1' })
      .filter('[data-period=' + state.period + ']').addClass('on').attr({ 'aria-checked': 'true', tabindex: '0' });
    $('#actDate').val(state.date);
    if (req) req.abort();
    $('#actTable').html('<p class="muted">Loading…</p>');
    req = ATS.get('ajax/activity-report.php', $.extend({ action: 'data' }, state)).done(render);
  }
  function num(v, strong) { return v ? (strong ? '<b>' + v + '</b>' : String(v)) : '<span class="muted">0</span>'; }

  function render(d) {
    last = d;
    $('#actLabel').text(d.label + (d.is_current ? ' (so far)' : '') + (d.future ? ' (future)' : ''));
    $('#actNext').prop('disabled', d.future || d.is_current);
    if (cfg.team) {
      var $r = $('#actRole'), $u = $('#actUser');
      if ($r.children().length === 1) $r.append(d.roles.map(function (r) { return '<option value="' + esc(r.slug) + '">' + esc(r.name) + '</option>'; }).join(''));
      if ($u.children().length === 1) $u.append(d.users.map(function (u) { return '<option value="' + esc(u.id) + '">' + esc(u.full_name) + (u.status !== 'active' ? ' (inactive)' : '') + '</option>'; }).join(''));
      $r.val(state.role); $u.val(state.user);
    }
    var byKey = {}; d.metrics.forEach(function (m) { byKey[m.key] = m; });
    $('#actCards').html(CARD.map(function (k) {
      return '<div class="card" title="' + esc(byKey[k].hint) + '"><span class="muted">' + esc(byKey[k].label) + '</span><strong>' + esc(d.totals[k]) + '</strong></div>';
    }).join(''));
    var active = d.rows.filter(function (r) { return r.active_in_period; }).length;
    $('#actCount').text(d.team ? active + ' of ' + d.rows.length + ' users active in this period' : '');
    if (!d.rows.length) { $('#actTable').html('<p class="muted">No users match these filters.</p>'); }
    else {
      $('#actTable').html('<div class="tablewrap"><table class="report-table act-table"><thead><tr><th>User</th>' +
        d.metrics.map(function (m) { return '<th title="' + esc(m.hint) + '">' + esc(m.label) + '</th>'; }).join('') + '</tr></thead><tbody>' +
        d.rows.map(function (r) {
          return '<tr class="' + (r.active_in_period ? '' : 'idle') + '"><td><b>' + esc(r.name) + '</b>' + (r.inactive ? ' <span class="tag">inactive</span>' : '') +
            '<br><span class="info">' + esc(r.role) + (r.active_in_period ? '' : ' · no activity') + '</span></td>' +
            d.metrics.map(function (m) {
              var v = r[m.key];
              if (m.key === 'followups_late' && v) return '<td><span class="tag danger">' + v + '</span></td>';
              return '<td>' + num(v, CARD.indexOf(m.key) !== -1) + '</td>';
            }).join('') + '</tr>';
        }).join('') +
        (d.rows.length > 1 ? '<tr class="total"><td><b>Total</b></td>' + d.metrics.map(function (m) { return '<td><b>' + esc(d.totals[m.key]) + '</b></td>'; }).join('') + '</tr>' : '') +
        '</tbody></table></div>');
    }
    if (d.by_day && d.by_day.length) {
      $('#actDayPanel').show();
      $('#actDays').html('<div class="tablewrap"><table class="report-table"><thead><tr><th>Day</th><th>Candidates mapped</th><th>Submissions</th><th>Interviews scheduled</th><th>Selected</th><th>Joined</th></tr></thead><tbody>' +
        d.by_day.map(function (x) {
          var dt = new Date(x.date + 'T00:00:00'), wk = dt.getDay() === 0 || dt.getDay() === 6;
          return '<tr class="' + (wk ? 'weekend' : '') + '"><td><a href="#" data-day="' + esc(x.date) + '">' + esc(ATS.fmtDate(x.date)) + '</a> <span class="info">' +
            ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][dt.getDay()] + '</span></td><td>' + num(x.candidates) + '</td><td>' + num(x.submissions) + '</td><td>' + num(x.interviews) +
            '</td><td>' + num(x.selected) + '</td><td>' + num(x.joined) + '</td></tr>';
        }).join('') + '</tbody></table></div>');
    } else { $('#actDayPanel').hide(); }
    if (cfg.canExport) {
      var q = $.param($.extend({ action: 'export' }, state));
      $('#actExport').html('<a class="secondary btnlink" href="' + esc(ATS.url('ajax/activity-report.php?' + q)) + '">Export CSV</a>');
    }
  }

  $(function () {
    readUrl();
    $('#actPeriod .seg-btn').on('click', function () { state.period = $(this).data('period'); load(); });
    // Arrow keys move and select within the radio group (Home / End jump to the first / last period)
    $('#actPeriod').on('keydown', '.seg-btn', function (e) {
      var $b = $('#actPeriod .seg-btn'), i = $b.index(this), n = $b.length, j = null;
      if (e.key === 'ArrowRight' || e.key === 'ArrowDown') j = (i + 1) % n;
      else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') j = (i - 1 + n) % n;
      else if (e.key === 'Home') j = 0; else if (e.key === 'End') j = n - 1;
      else if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); $(this).trigger('click'); return; }
      if (j === null) return;
      e.preventDefault();
      state.period = $b.eq(j).data('period'); load(); $b.eq(j).trigger('focus');
    });
    $('#actDate').on('change', function () { if (this.value) { state.date = this.value; load(); } });
    $('#actPrev').on('click', function () { if (last) { state.date = last.prev; load(); } });
    $('#actNext').on('click', function () { if (last) { state.date = last.next; load(); } });
    $('#actToday').on('click', function () { state.date = today(); load(); });
    $('#actRole').on('change', function () { state.role = this.value; load(); });
    $('#actUser').on('change', function () { state.user = this.value; load(); });
    $('#actDays').on('click', '[data-day]', function (e) { e.preventDefault(); state.period = 'daily'; state.date = $(this).data('day'); load(); });
    load();
  });
})(jQuery);

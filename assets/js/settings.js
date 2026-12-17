/* v1.9.46: Settings page - logo (administrators), live header preview, and the Email delivery list
   (10 a page, status tabs, search; Delete / Bulk delete for administrators only). */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc;

  /* ---------- Branding: live preview of the header bar while typing ---------- */
  function initial(t) { t = $.trim(t || ''); return t ? t.charAt(0).toUpperCase() : 'N'; }
  $('[name=company_name]').on('input', function () { $('#liveCompany').text(this.value || 'Company name'); $('#liveBadge').text(initial(this.value)); });

  /* ---------- v1.9.52: left-menu brand = logo or text ---------- */
  function setBrand(mode, text) {
    var $b = $('#sbBrand');
    $b.toggleClass('is-text', mode === 'text').toggleClass('is-both', mode === 'both');
    if (mode !== 'logo') { $('#sbName').text(text); $('#sbMark').text(initial(text)); $b.attr('title', text); }
  }
  $('[name=brandModeSel]').on('change', function () {
    var m = this.value;
    $('#brandTextBox').prop('hidden', m === 'logo').toggleClass('is-both', m === 'both'); $('#brandLogoBox').prop('hidden', m === 'text');
    var t = $.trim($('#brandText').val());
    // v1.9.54: Logo, or Logo + Text / Text when text is already typed, is saved straight away
    if (m === 'logo' || t) ATS.post('ajax/logo.php', { action: 'brand', brand_mode: m, brand_text: t }).done(function (r) { setBrand(r.brand_mode, r.brand_text); ATS.toast(r.message); });
  });
  $('#brandText').on('input', function () { $('#brandTextPrev').text(this.value || 'Text'); $('#brandTextMark').text(initial(this.value)); });
  $('#brandTextSave').on('click', function () {
    var $b = $(this), t = $.trim($('#brandText').val());
    if (!t) { ATS.toast('Type the text to show, for example "Neeha ATS".', 'warn'); return; }
    ATS.busy($b, true);
    ATS.post('ajax/logo.php', { action: 'brand', brand_mode: $('[name=brandModeSel]:checked').val() || 'text', brand_text: t }).done(function (r) { setBrand(r.brand_mode, r.brand_text); ATS.toast(r.message); })
      .always(function () { ATS.busy($b, false); });
  });
  $('[name=app_name]').on('input', function () { $('#liveApp').text(this.value || 'App name'); });

  /* ---------- Company logo (v1.9.45, administrators only) ---------- */
  // v1.9.48: the preview chip on this card, plus the logo at the top of the left menu (v1.9.50)
  function show(url, bg) {
    var $c = $('#logoPreview');
    if (bg) $c.toggleClass('is-light', bg === 'light');
    if (url) {
      $c.removeClass('is-fallback');
      var $img = $c.find('img.tb-logo');
      if (!$img.length) $img = $('<img class="tb-logo" alt="">').prependTo($c);
      $img.attr('src', url);
    }
    $('#sbLogo, .text-brand-logo').each(function () {
      if (bg) $(this).toggleClass('is-light', bg === 'light');
      if (url) $(this).attr('src', url);
    });
  }
  function failed(x) { if (x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Please check the file and try again.', 'error'); }
  $('#logoFile').on('change', function () { var f = this.files[0]; $('#logoFileName').text(f ? f.name : 'PNG, JPG or WebP, up to 2 MB'); });
  $('#logoUpload').on('click', function () {
    var f = $('#logoFile')[0].files[0], $b = $(this);
    if (!f) { ATS.toast('Choose an image file first.', 'warn'); $('#logoFile').trigger('click'); return; }
    if (f.size > 2 * 1024 * 1024) { ATS.toast('The logo must be 2 MB or smaller.', 'warn'); return; }
    var fd = new FormData(); fd.append('action', 'upload'); fd.append('logo', f);
    ATS.busy($b, true);
    ATS.post('ajax/logo.php', fd).done(function (r) {
      show(r.url); $('#logoSource').text('Uploaded'); $('#logoReset').prop('hidden', false);
      $('#logoFile').val(''); $('#logoFileName').text('PNG, JPG or WebP, up to 2 MB'); ATS.toast(r.message);
    }).fail(failed).always(function () { ATS.busy($b, false); });
  });
  $('#logoBg').on('change', function () {
    ATS.post('ajax/logo.php', { action: 'background', logo_bg: this.value }).done(function (r) { show(null, r.logo_bg); ATS.toast(r.message); });
  });
  $('#logoReset').on('click', function () {
    var $b = $(this); ATS.busy($b, true);
    ATS.post('ajax/logo.php', { action: 'reset' }).done(function (r) {
      show(r.url, r.logo_bg); $('#logoBg').val('navy'); $('#logoSource').text('Default'); $b.prop('hidden', true); ATS.toast(r.message);
    }).always(function () { ATS.busy($b, false); });
  });

  /* ---------- Email delivery list ---------- */
  if (!$('#setMailTable').length) return;
  var cls = { sent: 'success', failed: 'danger', skipped: 'warning', logged: 'warning' };
  var del = ATS.logDelete({ url: 'ajax/email-log.php', one: 'email log entry', many: 'email log entries',
    label: function (m) { return 'the "' + (m.event_label || 'email') + '" email to ' + (m.recipient_name || m.recipient_email || 'unknown') + ' (' + ATS.fmtDate(m.created_at, true) + ')'; } });
  var table = new ATS.DataTable({
    el: '#setMailTable', url: 'ajax/email-log.php', params: { action: 'list' }, base: ['action'], perPage: 10,
    empty: 'No emails have been logged yet.', zero: 'No emails match this filter.',
    onClear: function () { $('#mailQ').val(''); setTab(''); table.clearFilters(); },
    onLoad: function (r) {
      del.sync();
      var c = r.counts || {}, notSent = (c.skipped || 0) + (c.logged || 0);
      $('[data-mc=all]').text((c.sent || 0) + (c.failed || 0) + notSent);
      $('[data-mc=sent]').text(c.sent || 0);
      $('[data-mc=failed]').text(c.failed || 0).toggleClass('bad', (c.failed || 0) > 0);
      $('[data-mc=not_sent]').text(notSent);
    },
    columns: del.columns([
      { title: 'When', sort: 'created', render: function (m) { return '<span class="nowrap">' + ATS.fmtDate(m.created_at, true) + '</span>'; } },
      { title: 'Status', sort: 'status', render: function (m) { return '<span class="tag ' + (cls[m.status] || '') + '">' + esc(m.status_label) + '</span>'; } },
      { title: 'Email', sort: 'event', render: function (m) {
        return '<b>' + esc(m.event_label) + '</b>' + (m.req_code ? ' · <a href="' + ATS.url('modules/requirements/index.php?view=' + m.record_id) + '">' + esc(m.req_code) + '</a>' : '') +
          '<br><span class="info">' + esc(m.subject || '—') + '</span>';
      } },
      { title: 'To', sort: 'recipient', render: function (m) { return esc(m.recipient_name || '—') + (m.recipient_email ? '<br><span class="info">' + esc(m.recipient_email) + '</span>' : ''); } },
      { title: 'Details', render: function (m) { return '<span class="' + (m.status === 'failed' ? 'danger' : 'info') + '">' + esc(m.reason) + '</span>'; } }
    ])
  });
  del.bind(table);
  function setTab(status) {
    $('#mailTabs button').each(function () { var on = String($(this).data('status')) === status; $(this).toggleClass('on', on).attr('aria-selected', on ? 'true' : 'false'); });
  }
  $('#mailTabs').on('click', 'button', function () { var s = String($(this).data('status')); setTab(s); table.set({ status: s }); });
  $('#emailPanel').on('click', '[data-mailtab]', function () {
    var s = String($(this).data('mailtab')); setTab(s); table.set({ status: s });
    document.getElementById('mailTabs').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
  var timer;
  $('#mailQ').on('input', function () { var q = this.value; clearTimeout(timer); timer = setTimeout(function () { table.set({ q: q }); }, 250); });
  $(document).on('ats:mail-reload', function () { table.load(); });
  table.load();
})(jQuery);

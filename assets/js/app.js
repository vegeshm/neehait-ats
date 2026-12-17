/* Neeha ATS front-end: AJAX helpers, toasts, dialogs, data tables, forms
   and the four recruitment modules. The server re-checks every permission;
   hiding a button here is only for convenience. */
(function ($) {
  'use strict';
  var ATS = window.ATS = window.ATS || {};
  var csrf = $('meta[name="csrf-token"]').attr('content');

  ATS.url = function (p) { return (ATS.base || '') + '/' + String(p).replace(/^\//, ''); };
  ATS.can = function (mod, act) { var m = ATS.perms && ATS.perms[mod]; return !!(m && m[act || 'view']); };
  var esc = ATS.esc = function (x) {
    return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  ATS.fmtDate = function (s, withTime) {
    if (!s) return '';
    var d = new Date(String(s).replace(' ', 'T'));
    if (isNaN(d)) return esc(s);
    var opt = { day: '2-digit', month: 'short', year: 'numeric' };
    if (withTime) { opt.hour = '2-digit'; opt.minute = '2-digit'; }
    return d.toLocaleString('en-GB', opt);
  };

  /** Created date for list cells: "10 Nov 2026" with the time underneath (v1.6.3). */
  ATS.createdCell = function (s, by) {
    if (!s) return '<span class="muted">—</span>';
    var d = new Date(String(s).replace(' ', 'T'));
    if (isNaN(d)) return esc(s);
    return '<span class="date-main">' + d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + '</span>' +
      '<span class="info date-sub">' + d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) + (by ? ' · ' + esc(by) : '') + '</span>';
  };

  /** v1.9.16: date as DD-MM-YYYY (Candidate Tracker "Created Date"); the full date and time show on hover. */
  ATS.fmtDMY = function (s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ''));
    return m ? m[3] + '-' + m[2] + '-' + m[1] : '';
  };
  ATS.dmyCell = function (s) {
    var d = ATS.fmtDMY(s);
    if (!d) return '<span class="muted">—</span>';
    var t = /\d{2}:\d{2}/.exec(String(s));
    return '<span class="date-main" title="Created ' + esc(d + (t ? ' ' + t[0] : '')) + '">' + esc(d) + '</span>';
  };

  /* ---------- toasts ---------- */
  ATS.toast = function (msg, type) {
    var $t = $('<div class="toast-msg ' + (type === 'error' ? 'err' : type === 'warn' ? 'warn' : 'ok') + '" role="status"><span></span><button aria-label="Dismiss">×</button></div>');
    $t.find('span').text(msg);
    $t.find('button').on('click', function () { $t.remove(); });
    $('#toasts').append($t);
    setTimeout(function () { $t.fadeOut(300, function () { $t.remove(); }); }, type === 'error' || type === 'warn' ? 8000 : 3500);
  };
  /** Shows the result of a recruiter notification email returned by the server (if any). */
  ATS.emailToast = function (email) {
    if (!email || !email.message) return;
    ATS.toast(email.message, email.status === 'failed' || email.status === 'skipped' || email.status === 'logged' ? 'warn' : 'ok');
  };

  /* ---------- AJAX ---------- */
  $.ajaxSetup({ headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' } });
  function handleFail(xhr) {
    var r = xhr.responseJSON || {};
    if (xhr.statusText === 'abort') return r; // replaced by a newer request (e.g. search typing): not an error
    if (xhr.status === 401) { window.location = ATS.url('login.php?next=' + encodeURIComponent(location.pathname + location.search)); return r; }
    if (xhr.status === 403 && /change your password/i.test(r.message || '')) { window.location = ATS.url('modules/profile/index.php?change=1'); return r; }
    if (xhr.status !== 422 && !(xhr.status === 409 && (r.duplicate || r.duplicates || r.client_duplicate))) ATS.toast(r.message || ('Request failed (' + xhr.status + '). Check your connection and try again.'), 'error');
    return r;
  }
  ATS.get = function (url, data) {
    return $.ajax({ url: ATS.url(url), data: data, dataType: 'json', cache: false }).fail(handleFail);
  };
  ATS.post = function (url, data) {
    var isForm = data instanceof FormData;
    if (isForm) data.append('csrf', csrf); else data = $.extend({ csrf: csrf }, data);
    return $.ajax({ url: ATS.url(url), method: 'POST', data: data, dataType: 'json', processData: !isForm, contentType: isForm ? false : 'application/x-www-form-urlencoded; charset=UTF-8' }).fail(handleFail);
  };
  ATS.busy = function ($btn, on) {
    if (on) { $btn.data('label', $btn.html()).prop('disabled', true).html('<span class="spinner"></span>' + esc($btn.text())); }
    else { $btn.prop('disabled', false).html($btn.data('label')); }
  };

  /* ---------- dialogs ---------- */
  $(document).on('click', 'dialog [data-close]', function (e) { e.preventDefault(); this.closest('dialog').close(); });
  ATS.confirm = function (opts) {
    var d = document.getElementById('confirmModal');
    $('#confirmTitle').text(opts.title || 'Are you sure?');
    $('#confirmText').text(opts.text || '');
    var $ok = $('#confirmOk').text(opts.ok || 'Delete').attr('class', opts.danger === false ? 'primary' : 'dangerbtn');
    return new Promise(function (resolve) {
      $ok.off('click').on('click', function () { d.close(); resolve(true); });
      $(d).off('close.c').on('close.c', function () { resolve(false); });
      d.showModal();
    });
  };
  ATS.showDetail = function (title, html, buttons) {
    $('#detailTitle').text(title);
    $('#detailBody').html(html);
    var $a = $('#detailActions').empty();
    (buttons || []).forEach(function (b) { $a.append(b); });
    $a.append('<button class="secondary" data-close>Close</button>');
    document.getElementById('detailModal').showModal();
  };

  /* ---------- generic AJAX forms (settings, profile) ---------- */
  ATS.showErrors = function ($form, errors, message) {
    $form.find('.invalid').removeClass('invalid');
    $form.find('.field-error').remove();
    var $alert = $form.find('.form-alert');
    if (message) $alert.text(message).removeClass('hidden'); else $alert.addClass('hidden');
    $.each(errors || {}, function (name, msg) {
      var $in = $form.find('[name="' + name + '"]').first();
      var $label = $in.closest('label');
      if (!$label.length) { $label = $form.find('[data-field="' + name + '"]'); }
      $label.addClass('invalid').append($('<span class="field-error"></span>').text(msg));
    });
    var $first = $form.find('.invalid :input').first();
    if ($first.length && $first.is('textarea[data-rich]') && ATS.Rich && ATS.Rich.focus($first.attr('name'))) return;
    if ($first.length) $first.trigger('focus');
  };
  $(document).on('submit', 'form[data-ajax]', function (e) {
    e.preventDefault();
    var $f = $(this), $btn = $f.find('[type=submit]');
    ATS.busy($btn, true);
    ATS.post($f.data('ajax').replace(ATS.base, ''), $f.serialize() ? Object.fromEntries(new FormData(this)) : {})
      .done(function (r) {
        ATS.showErrors($f, {});
        ATS.toast(r.message || 'Saved.');
        if ($f.data('reload')) setTimeout(function () { location.href = ATS.url('dashboard.php'); }, 900);
      })
      .fail(function (x) { var r = x.responseJSON || {}; if (x.status === 422) ATS.showErrors($f, r.errors, null); })
      .always(function () { ATS.busy($btn, false); });
  });

  /* ---------- "View as" (HR Director) ---------- */
  $('#viewAs').on('change', function () {
    ATS.post('ajax/scope.php', { view_as: this.value }).done(function () { location.reload(); });
  });
  $(document).on('click', '.card.clickable', function (e) { if (!$(e.target).closest('a').length) location.href = $(this).data('href'); });

  /* ---------- DataTable: sortable, paginated AJAX table ---------- */
  ATS.DataTable = function (opts) {
    var self = this;
    this.opts = $.extend({ params: {}, pager: true, perPage: null, empty: 'No records found.', zero: 'No records match these filters.' }, opts);
    this.state = $.extend({ page: 1, sort: null, dir: null }, this.opts.params);
    // v1.9.20: keys that are not a search or filter (an empty result with any other key set is "filtered empty")
    this.base = ['page', 'sort', 'dir', 'per_page'].concat(this.opts.base || Object.keys(this.opts.params));
    if (this.opts.perPage) this.state.per_page = this.opts.perPage;
    this.$el = $(opts.el);
    this.$panel = this.$el.closest('.panel');
    this.$el.on('click', 'th.sortable', function () {
      var key = $(this).data('sort');
      self.state.dir = (self.state.sort === key && self.state.dir === 'asc') ? 'desc' : 'asc';
      self.state.sort = key; self.state.page = 1; self.load();
    });
    this.$el.on('click', '.pager [data-page]', function () { self.state.page = +$(this).data('page'); self.load(); });
    this.$el.on('change', '.pager select', function () { self.state.per_page = this.value; self.state.page = 1; self.load(); });
    this.$el.on('click', '[data-clear-filters]', function () { if (self.opts.onClear) self.opts.onClear(); else self.clearFilters(); });
  };
  /** v1.9.20: true when a search or filter is applied. */
  ATS.DataTable.prototype.hasFilters = function () {
    var s = this.state, base = this.base;
    return Object.keys(s).some(function (k) { return base.indexOf(k) === -1 && s[k] != null && String(s[k]).trim() !== ''; });
  };
  /** v1.9.20: removes every search and filter and reloads (the page clears its own inputs in opts.onClear). */
  ATS.DataTable.prototype.clearFilters = function () {
    var s = this.state, base = this.base, p = {};
    Object.keys(s).forEach(function (k) { if (base.indexOf(k) === -1) p[k] = ''; });
    return this.set(p);
  };
  /** v1.9.20: empty-table message: "nothing recorded yet" vs "nothing matches" with a Clear filters button. */
  ATS.emptyState = function (filtered, empty, zero) {
    return filtered
      ? '<div class="empty-state" role="status"><b>' + esc(zero) + '</b><br><span class="info">Try a different search or remove a filter.</span><br><button type="button" class="secondary" data-clear-filters>Clear filters</button></div>'
      : '<div class="empty-state" role="status">' + esc(empty) + '</div>';
  };
  ATS.DataTable.prototype.set = function (params) { $.extend(this.state, params, { page: 1 }); return this.load(); };
  ATS.DataTable.prototype.load = function () {
    var self = this, o = this.opts;
    this.$panel.addClass('loading');
    var req = ATS.get(o.url, this.state).done(function (r) {
      self.data = r;
      self.state.sort = r.sort || self.state.sort; self.state.dir = r.dir || self.state.dir;
      var head = o.columns.map(function (c) {
        var cls = c.sort ? 'sortable' + (self.state.sort === c.sort ? ' ' + self.state.dir : '') : '';
        return '<th' + (cls ? ' class="' + cls + '" data-sort="' + c.sort + '"' : (c.cls ? ' class="' + c.cls + '"' : '')) + '>' + (c.head || esc(c.title || '')) + '</th>';
      }).join('');
      var body = (r.rows || []).map(function (row) {
        return '<tr data-id="' + esc(row.id) + '"' + (self.selected && self.selected[row.id] ? ' class="selected"' : '') + '>' + o.columns.map(function (c) {
          return '<td' + (c.cls ? ' class="' + c.cls + '"' : '') + (c.title ? ' data-label="' + esc(c.title) + '"' : '') + '>' + c.render(row) + '</td>';
        }).join('') + '</tr>';
      }).join('') || '<tr><td colspan="' + o.columns.length + '" class="empty">' + ATS.emptyState(self.hasFilters(), o.empty, o.zero) + '</td></tr>';
      var html = '<div class="tablewrap"><table' + (o.cards ? ' class="resp-table"' : '') + '><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table></div>';
      if (o.pager && r.total > 0) html += self.pagerHtml(r);
      self.$el.html(html);
      if (o.onLoad) o.onLoad(r, self);
      // v1.9.23: matching words of the search box get a yellow highlight
      ATS.highlight(self.$el.find('tbody'), ATS.searchTerms(self.state, o.hlKeys || ['q']));
    }).always(function () { self.$panel.removeClass('loading'); });
    return req;
  };
  ATS.DataTable.prototype.pagerHtml = function (r) {
    var from = (r.page - 1) * r.per_page + 1, to = Math.min(r.total, r.page * r.per_page), pages = [], i;
    for (i = 1; i <= r.pages; i++) {
      if (i === 1 || i === r.pages || Math.abs(i - r.page) <= 2) pages.push(i);
      else if (pages[pages.length - 1] !== '…') pages.push('…');
    }
    return '<div class="pager"><span>Showing ' + from + '–' + to + ' of ' + r.total + '</span><div class="pages">' +
      '<button data-page="' + (r.page - 1) + '"' + (r.page <= 1 ? ' disabled' : '') + ' aria-label="Previous page">‹</button>' +
      pages.map(function (p) { return p === '…' ? '<span>…</span>' : '<button data-page="' + p + '"' + (p === r.page ? ' class="current" aria-current="page"' : '') + '>' + p + '</button>'; }).join('') +
      '<button data-page="' + (r.page + 1) + '"' + (r.page >= r.pages ? ' disabled' : '') + ' aria-label="Next page">›</button></div>' +
      '<label>Rows <select>' + [10, 25, 50, 100].map(function (n) { return '<option' + (n === r.per_page ? ' selected' : '') + '>' + n + '</option>'; }).join('') + '</select></label></div>';
  };

  /* ---------- v1.9.23: highlight search matches (yellow) ---------- */
  var HL_STOP = ['years', 'year', 'yrs', 'yr', 'exp', 'experience', 'and', 'or', 'not', 'with', 'of', 'the', 'in', 'to', 'for', 'at', 'on', 'by', 'a', 'an'];
  /** Words to highlight from the search / text filter values in state[keys]: "quoted phrases" stay whole,
      other text is split on spaces, commas and semicolons; one-letter words, joining words and
      experience numbers ("5", "5+", "3yrs") are skipped. Longest first so "JavaScript" wins over "Java". */
  ATS.searchTerms = function (state, keys) {
    var out = [], seen = {};
    function add(t) {
      t = String(t).replace(/^["'(\[.:]+|["')\].:]+$/g, '').trim();
      var k = t.toLowerCase();
      if (t.length < 2 || seen[k] || HL_STOP.indexOf(k) !== -1 || /^\d{1,2}(\.\d+)?\+?(yrs?|years?)?$/i.test(t)) return;
      seen[k] = 1; out.push(t);
    }
    (keys || []).forEach(function (key) {
      var v = state && state[key];
      if (v == null || typeof v === 'object') return;
      v = String(v).replace(/"([^"]+)"/g, function (m, phrase) { add(phrase); return ' '; });
      v.split(/[\s,;|]+/).forEach(add);
    });
    return out.sort(function (a, b) { return b.length - a.length; }).slice(0, 20);
  };
  // Text that is never highlighted: buttons, icons, form fields, action links and empty-table messages
  var HL_SKIP = 'mark.search-hl,script,style,textarea,input,select,option,svg,button:not(.link),.actions-cell,.row-actions,.row-links,.sel-cell,.cdb-search-link,.contact-btns,.empty-state,.cdb-empty,.dt-empty,thead';
  /** Wraps every case-insensitive match of terms inside $root (text only: tags, links and badges stay as they are)
      in <mark class="search-hl">. Called with no terms it removes the old highlight. */
  /** v1.9.31: a Requirement ID (e.g. NEEHA-REQ-0056) as a link that opens the Requirements page in a new tab,
      filtered to that one requirement (modules/requirements/index.php?requirement=ID). Plain text when the
      user cannot open Requirements or the ID is not a normal ID. */
  ATS.REQ_ID_RE = /^[A-Za-z0-9][A-Za-z0-9._\/-]{0,49}$/;
  ATS.reqLink = function (code, on) {
    code = String(code == null ? '' : code).trim();
    if (!on || !ATS.REQ_ID_RE.test(code)) return esc(code);
    return '<a class="req-link" href="' + esc(ATS.url('modules/requirements/index.php?requirement=' + encodeURIComponent(code))) + '" target="_blank" rel="noopener noreferrer"' +
      ' title="Open ' + esc(code) + ' in Requirements (new tab)">' + esc(code) + '</a>';
  };

  ATS.highlight = function ($root, terms) {
    $root = $($root);
    $root.find('mark.search-hl').each(function () { var p = this.parentNode; p.replaceChild(document.createTextNode(this.textContent), this); p.normalize(); });
    if (!terms || !terms.length) return;
    var re = new RegExp('(' + terms.map(function (t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|') + ')', 'gi');
    $root.each(function () {
      var walker = document.createTreeWalker(this, NodeFilter.SHOW_TEXT, null), nodes = [], n;
      while ((n = walker.nextNode())) {
        if (!n.nodeValue.trim() || !n.parentNode || $(n.parentNode).closest(HL_SKIP).length) continue;
        re.lastIndex = 0;
        if (re.test(n.nodeValue)) nodes.push(n);
      }
      nodes.forEach(function (node) {
        var text = node.nodeValue, frag = document.createDocumentFragment(), last = 0, m;
        re.lastIndex = 0;
        while ((m = re.exec(text))) {
          if (!m[0].length) { re.lastIndex++; continue; }
          if (m.index > last) frag.appendChild(document.createTextNode(text.slice(last, m.index)));
          var mk = document.createElement('mark'); mk.className = 'search-hl'; mk.textContent = m[0];
          frag.appendChild(mk); last = m.index + m[0].length;
        }
        if (last < text.length) frag.appendChild(document.createTextNode(text.slice(last)));
        node.parentNode.replaceChild(frag, node);
      });
    });
  };

  /** Small badge with the status of the last recruiter email for a requirement (links to the Email Log). */
  ATS.emailBadge = function (r) {
    if (!r.last_email_status) return '';
    var m = { sent: ['success', 'Email sent'], failed: ['danger', 'Email failed'], skipped: ['warning', 'Email not sent'], logged: ['warning', 'Email not sent (log)'] }[r.last_email_status] || ['', r.last_email_status];
    return '<br><a class="tag ' + m[0] + '" style="margin-top:4px;display:inline-block;text-decoration:none" title="Last recruiter email – open Email Log" href="' +
      ATS.url('modules/email-log/index.php') + '">✉ ' + esc(m[1]) + '</a>';
  };

  /* ---------- v1.7: one-click contact (call, WhatsApp, email) ---------- */
  /** Digits for tel: / wa.me links: 10-digit mobiles get the country code from Settings (default 91). */
  ATS.phoneDigits = function (phone) {
    var d = String(phone || '').replace(/\D+/g, '');
    if (d.indexOf('00') === 0) d = d.slice(2);
    var cc = String(ATS.waCountry || '91');
    if (d.length === 11 && d.charAt(0) === '0') d = d.slice(1);
    if (d.length === 10) d = cc + d;
    return d.length >= 8 ? d : '';
  };
  var CONTACT_ICONS = {
    call: '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
    whatsapp: '<path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.5A8.4 8.4 0 1 1 21 11.5z"/><path d="M9 9.5c.3 1.6 1.9 3.6 3.6 4.4l1.1-1.1 2 .9c-.2 1-1.1 1.7-2.1 1.6-3-.3-5.8-3.1-6-6.1 0-1 .7-1.9 1.6-2.1l.9 2z"/>',
    email: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/>'
  };
  function contactIcon(ch) {
    return '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + CONTACT_ICONS[ch] + '</svg>';
  }
  /** c = { id (candidate id), name, phone, email, role }. Clicking a button also records "Last contacted". */
  ATS.contactButtons = function (c) {
    if (!c || !c.id) return '';
    var digits = ATS.phoneDigits(c.phone), first = String(c.name || '').trim().split(/\s+/)[0] || '';
    var msg = 'Hello ' + first + ', this is ' + ((ATS.me && ATS.me.name) || '') + ' from ' + (ATS.company || 'Neeha IT Services') +
      (c.role ? ' regarding the ' + c.role + ' opportunity' : '') + '. Is this a good time to talk?';
    var h = '';
    if (digits) {
      h += '<a class="contact-btn call" data-contact="call" data-cid="' + esc(c.id) + '" href="tel:+' + esc(digits) + '" title="Call ' + esc(c.phone) + '" aria-label="Call ' + esc(c.name) + '">' + contactIcon('call') + '</a>';
      h += '<a class="contact-btn wa" data-contact="whatsapp" data-cid="' + esc(c.id) + '" href="https://wa.me/' + esc(digits) + '?text=' + encodeURIComponent(msg) + '" target="_blank" rel="noopener" title="WhatsApp ' + esc(c.phone) + '" aria-label="WhatsApp ' + esc(c.name) + '">' + contactIcon('whatsapp') + '</a>';
    }
    if (c.email) {
      var subj = (c.role ? c.role + ' opportunity' : 'Job opportunity') + ' - ' + (ATS.company || 'Neeha IT Services');
      h += '<a class="contact-btn mail" data-contact="email" data-cid="' + esc(c.id) + '" href="mailto:' + esc(c.email) + '?subject=' + encodeURIComponent(subj) + '" title="Email ' + esc(c.email) + '" aria-label="Email ' + esc(c.name) + '">' + contactIcon('email') + '</a>';
    }
    return h ? '<span class="contact-btns">' + h + '</span>' : '';
  };
  /** "Last contacted" text: "Today · Call · Priya" / "5 days ago" / "Never contacted". */
  ATS.lastContact = function (at, channel, by) {
    if (!at) return '<span class="muted">Never contacted</span>';
    var d = new Date(String(at).replace(' ', 'T')), days = Math.floor((new Date().setHours(0, 0, 0, 0) - new Date(d).setHours(0, 0, 0, 0)) / 864e5);
    var when = days <= 0 ? 'Today' : days === 1 ? 'Yesterday' : days + ' days ago';
    var ch = { call: 'Call', whatsapp: 'WhatsApp', email: 'Email', sms: 'SMS', meeting: 'Meeting', other: 'Other' }[channel] || '';
    var stale = days >= (ATS.staleDays || 5);
    return '<span class="' + (stale ? 'danger' : '') + '" title="' + esc(ATS.fmtDate(at, true)) + '">' + when + '</span>' + (ch || by ? '<span class="info"> · ' + esc([ch, by].filter(Boolean).join(' · ')) + '</span>' : '');
  };
  $(document).on('click', '.contact-btn[data-contact]', function () {
    var $a = $(this), id = $a.data('cid');
    // The link itself opens the phone / WhatsApp / mail app; this only records the contact
    ATS.post('ajax/crud.php', { module: 'candidates', action: 'contact', id: id, channel: $a.data('contact') }).done(function (r) {
      $('[data-lastc="' + id + '"]').html(ATS.lastContact(r.last_contacted_at, r.last_contact_channel, r.last_contacted_by_name));
    });
  });

  /* ---------- v1.7: interviews ---------- */
  var IV_ROUNDS = ['L1', 'L2', 'L3', 'Client', 'Managerial', 'HR', 'Final'], IV_MODES = ['Video call', 'Phone', 'In person'],
    IV_STATUSES = ['Scheduled', 'Completed', 'Cancelled', 'No show'], IV_RESULTS = ['Selected', 'Next round', 'On hold', 'Rejected'];
  ATS.ivStatusTag = function (s) {
    return '<span class="tag ' + ({ Scheduled: '', Completed: 'success', Cancelled: 'grey', 'No show': 'danger' }[s] || '') + '">' + esc(s) + '</span>';
  };
  ATS.ivResultTag = function (s) {
    return s ? '<span class="tag ' + ({ Selected: 'success', 'Next round': 'success', 'On hold': 'warning', Rejected: 'danger' }[s] || '') + '">' + esc(s) + '</span>' : '';
  };
  function pad2(n) { return (n < 10 ? '0' : '') + n; }
  function localInput(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()) + 'T' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()); }
  /** Link, phone or address of an interview, as a clickable link when it is a URL. */
  function ivPlace(v) {
    if (!v) return '';
    return /^https?:\/\//i.test(v) ? '<a href="' + esc(v) + '" target="_blank" rel="noopener">' + esc(v.length > 60 ? v.slice(0, 57) + '…' : v) + '</a>' : esc(v);
  }
  /** Opens the Schedule / Edit interview dialog. sub = submission row (id, sub_code, candidate_name, requirement_code). */
  ATS.openInterviewForm = function (sub, iv, onSaved) {
    var d = document.getElementById('interviewModal');
    if (!d) {
      $('body').append('<dialog id="interviewModal" aria-labelledby="ivTitle"><h3 id="ivTitle"></h3><form id="ivForm" novalidate>' +
        '<div class="form-alert hidden"></div><div class="dlg-scroll"><div class="fields" id="ivFields"></div></div>' +
        '<div class="actions"><button type="button" class="secondary" data-close>Cancel</button><button class="primary" type="submit" id="ivSave">Save</button></div></form></dialog>');
      d = document.getElementById('interviewModal');
    }
    var v = iv || {}, isNew = !iv;
    var when = v.scheduled_at ? String(v.scheduled_at).replace(' ', 'T').slice(0, 16) : (function () { var t = new Date(); t.setDate(t.getDate() + 1); t.setHours(11, 0, 0, 0); return localInput(t); })();
    var sel = function (name, opts, val, blank) {
      return '<select name="' + name + '">' + (blank ? '<option value="">' + esc(blank) + '</option>' : '') + opts.map(function (o) { return '<option' + (o === val ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>';
    };
    ATS.Rich.detach(d); // v1.9.11: editor of the previous interview
    $('#ivTitle').text((isNew ? 'Schedule Interview' : 'Interview ' + (v.round || '')) + ' · ' + (sub.candidate_name || '') + ' → ' + (sub.requirement_code || ''));
    $('#ivFields').html(
      '<label data-field="round">Round <span class="req">*</span>' + sel('round', IV_ROUNDS, v.round || (sub.interview_count > 0 ? 'L2' : 'L1')) + '</label>' +
      '<label data-field="scheduled_at">Date &amp; time <span class="req">*</span><input type="datetime-local" name="scheduled_at" value="' + esc(when) + '" required></label>' +
      '<label data-field="duration_min">Duration (minutes)<input type="number" name="duration_min" min="5" max="600" step="5" value="' + esc(v.duration_min || 60) + '"></label>' +
      '<label data-field="mode">Mode <span class="req">*</span>' + sel('mode', IV_MODES, v.mode || 'Video call') + '</label>' +
      '<label class="wide" data-field="location">Meeting link, phone number or address<input name="location" maxlength="500" value="' + esc(v.location) + '" placeholder="e.g. Teams / Google Meet link, or the office address"></label>' +
      '<label class="wide" data-field="interviewer">Interviewer / panel<input name="interviewer" maxlength="200" value="' + esc(v.interviewer) + '" placeholder="Name and role, if the client shared it"></label>' +
      '<h4 class="wide form-group-title">After the interview</h4>' +
      '<label data-field="status">Interview status' + sel('status', IV_STATUSES, v.status || 'Scheduled') + '</label>' +
      '<label data-field="result">Result' + sel('result', IV_RESULTS, v.result || '', '— Not known yet —') + '</label>' +
      '<div class="wide rich-field" data-field="feedback"><span class="rf-label">Interview feedback</span><textarea name="feedback" data-rich data-height="220" rows="6" placeholder="What the client said, strengths, gaps, next steps">' + esc(ATS.Rich.toEditor(v.feedback)) + '</textarea></div>' +
      '<p class="wide hint" style="margin:0">' + (isNew ? 'Saving moves the submission to <b>Interview</b> and emails the recruiter. A reminder email is sent before the interview.' :
        'Changing the date or cancelling emails the recruiter. Update the submission status (e.g. Selected or Rejected) from the Submissions list.') + '</p>');
    var $f = $('#ivForm');
    $f.find('.form-alert').addClass('hidden');
    $('#ivSave').text(isNew ? 'Schedule Interview' : 'Save Interview').prop('disabled', false);
    $f.off('submit').on('submit', function (e) {
      e.preventDefault();
      ATS.Rich.save(); // v1.9.11
      var $b = $('#ivSave');
      if ($b.prop('disabled')) return;
      var fd = new FormData(this);
      fd.append('action', 'save'); fd.append('submission_id', sub.id); fd.append('id', iv ? iv.id : 0);
      ATS.busy($b, true);
      ATS.post('ajax/interviews.php', fd).done(function (r) {
        d.close(); ATS.toast(r.message); ATS.emailToast(r.email); if (onSaved) onSaved(r);
      }).fail(function (x) { var r = x.responseJSON || {}; if (x.status === 422) ATS.showErrors($f, r.errors, r.message); })
        .always(function () { ATS.busy($b, false); });
    });
    $(d).off('close.rich').on('close.rich', function () { ATS.Rich.detach(d); });
    d.showModal();
    ATS.Rich.attach($f);
  };
  function interviewList(items, canEdit) {
    if (!items || !items.length) return '<p class="muted">No interviews yet.</p>';
    return '<ul class="timeline iv-list">' + items.map(function (i) {
      var meta = [esc(i.mode), i.duration_min ? esc(i.duration_min) + ' min' : '', i.interviewer ? 'Interviewer: ' + esc(i.interviewer) : '', ivPlace(i.location)].filter(Boolean).join(' · ');
      return '<li><b>' + esc(i.round) + ' · ' + ATS.fmtDate(i.scheduled_at, true) + '</b> ' + ATS.ivStatusTag(i.status) + ' ' + ATS.ivResultTag(i.result) +
        (canEdit ? ' <button type="button" class="icon-btn icon-sm" data-iv-edit="' + esc(i.id) + '" title="' + (i.status === 'Scheduled' ? 'Edit / record feedback' : 'Edit') + '" aria-label="' + (i.status === 'Scheduled' ? 'Edit / record feedback' : 'Edit') + '">' + iconSvg('edit') + '</button>' : '') +
        (meta ? '<br><span class="info">' + meta + '</span>' : '') + (i.feedback ? ATS.Rich.display(i.feedback, 'iv-feedback') : '') + '</li>';
    }).join('') + '</ul>';
  }
  /** "27 Nov, 11:00 · L1" for the next-interview cell. */
  function nextInterview(raw) {
    if (!raw) return '';
    var p = String(raw).split('|');
    return '<span class="iv-next" title="Next interview">' + esc(p[1] || '') + ' · ' + ATS.fmtDate(p[0], true) + '</span>';
  }

  /* ---------- v1.8: email the profile to the client ---------- */
  ATS.openClientEmail = function (sub, onSent) {
    var d = document.getElementById('clientMailModal');
    if (!d) {
      $('body').append('<dialog id="clientMailModal" class="wide-dialog" aria-labelledby="cmTitle"><h3 id="cmTitle"></h3><form id="cmForm" novalidate>' +
        '<div class="form-alert hidden"></div><div class="dlg-scroll"><div id="cmRoute" class="notice" style="margin:0 0 12px"></div><div class="fields" id="cmFields"></div></div>' +
        '<div class="actions"><button type="button" class="secondary" data-close>Cancel</button><button type="button" class="secondary" id="cmCopy">Copy text</button>' +
        '<button class="primary" type="submit" id="cmSend">Send Email</button></div></form></dialog>');
      d = document.getElementById('clientMailModal');
    }
    var $f = $('#cmForm'), opts = { ctc: 0, contact: 0 };
    $('#cmTitle').text('Email profile to client · ' + (sub.candidate_name || '') + ' → ' + (sub.requirement_code || ''));
    function draft(keepAddresses) {
      return ATS.get('ajax/client-email.php', { action: 'draft', submission_id: sub.id, ctc: opts.ctc, contact: opts.contact }).done(function (r) {
        var m = r.draft;
        if (keepAddresses) { $f.find('[name=body]').val(m.body); return; }
        $('#cmRoute').html('<b>SUBMIT TO: ' + esc(m.client_name) + '</b>' + (m.client_type ? ' <span class="info">(' + esc(m.client_type) + ')</span>' : '') +
          (m.emailed_at ? '<br><span class="info">Already emailed to the client on ' + ATS.fmtDate(m.emailed_at, true) + '.</span>' : '') +
          (m.to ? '' : '<br><span class="danger">No email address is saved for this client. Type it below, or add it under Clients.</span>'));
        $('#cmFields').html(
          '<label class="wide" data-field="to">To <span class="req">*</span><input name="to" value="' + esc(m.to) + '" placeholder="client@company.com (separate several with commas)"></label>' +
          '<label class="wide" data-field="cc">Cc<input name="cc" value="' + esc(m.cc) + '" placeholder="Optional"></label>' +
          '<label class="wide" data-field="subject">Subject <span class="req">*</span><input name="subject" maxlength="200" value="' + esc(m.subject) + '"></label>' +
          '<div class="wide cm-opts"><label class="check"><input type="checkbox" id="cmCtc"> Include current / expected CTC</label>' +
          '<label class="check"><input type="checkbox" id="cmContact"> Include candidate mobile and email</label>' +
          '<label class="check"><input type="checkbox" name="attach_resume" value="1"' + (m.has_resume ? ' checked' : ' disabled') + '> Attach resume' + (m.has_resume ? ' <span class="info">(' + esc(m.resume_name || 'resume') + ')</span>' : ' <span class="info">(no resume uploaded)</span>') + '</label>' +
          (m.status === 'Submitted' ? '<label class="check"><input type="checkbox" name="move_status" value="1" checked> Set status to Client Review</label>' : '') + '</div>' +
          '<label class="wide" data-field="body">Message <span class="req">*</span><textarea name="body" rows="14" maxlength="10000">' + esc(m.body) + '</textarea>' +
          '<span class="hint">Edit freely before sending. Replies go to your own email address.</span></label>');
        $('#cmCtc').prop('checked', !!opts.ctc); $('#cmContact').prop('checked', !!opts.contact);
      });
    }
    $f.off('change.cm').on('change.cm', '#cmCtc,#cmContact', function () {
      opts.ctc = $('#cmCtc').is(':checked') ? 1 : 0; opts.contact = $('#cmContact').is(':checked') ? 1 : 0; draft(true);
    });
    $('#cmCopy').off('click').on('click', function () {
      copyText($f.find('[name=subject]').val() + '\n\n' + $f.find('[name=body]').val()).then(function () { ATS.toast('Subject and message copied.'); },
        function () { ATS.toast('Could not copy automatically. Select the text and copy it.', 'warn'); });
    });
    $f.off('submit').on('submit', function (e) {
      e.preventDefault();
      var $b = $('#cmSend'); if ($b.prop('disabled')) return;
      var fd = new FormData(this); fd.append('action', 'send'); fd.append('submission_id', sub.id);
      ATS.busy($b, true);
      ATS.post('ajax/client-email.php', fd).done(function (r) { d.close(); ATS.toast(r.message, r.status === 'sent' ? 'ok' : 'warn'); if (onSent) onSent(r); })
        .fail(function (x) { var r = x.responseJSON || {}; if (x.status === 422) ATS.showErrors($f, r.errors, r.message); })
        .always(function () { ATS.busy($b, false); });
    });
    $f.find('.form-alert').addClass('hidden');
    $('#cmFields').html('<p class="muted">Preparing the email…</p>'); $('#cmRoute').empty();
    $('#cmSend').prop('disabled', false);
    draft(false);
    d.showModal();
  };

  /* ---------- status tags ---------- */
  /** 150000 + 'INR' -> "₹1,50,000"; other currencies in the en-US style. */
  ATS.money = function (v, cur) {
    if (v === null || v === undefined || v === '') return '—';
    var n = +v, sym = { INR: '₹', USD: '$', EUR: '€', GBP: '£' }[cur] || ((cur || '') + ' ');
    try { return sym + n.toLocaleString(cur === 'INR' ? 'en-IN' : 'en-US', { maximumFractionDigits: 2 }); } catch (e) { return sym + n.toFixed(2); }
  };
  var STATUS_COLORS = { 'Completed': 'grey', 'Backed out': 'danger', 'Terminated': 'danger', 'Active': 'success', 'Joined': 'success', 'Selected': 'success', 'Placed': 'success', 'Filled': 'success',
    'On Hold': 'warning', 'Interview': 'warning', 'Client Review': 'warning', 'Screening': 'warning',
    'Rejected': 'danger', 'Closed': 'grey', 'Inactive': 'grey', 'inactive': 'grey', 'active': 'success' };
  ATS.statusColor = function (s) { return STATUS_COLORS[s] || ''; };
  ATS.statusTag = function (s) {
    return '<span class="tag ' + ATS.statusColor(s) + '">' + esc(s) + '</span>';
  };
  /** v1.9.12: status drop-down shown in a list row (same colours as the status tag). */
  ATS.statusSelect = function (attr, id, current, options, label) {
    var opts = options.slice();
    if (current && opts.indexOf(current) === -1) opts.unshift(current); // an old value not in the list stays visible
    return '<select class="status-select ' + ATS.statusColor(current) + '" ' + attr + '="' + esc(id) + '" data-prev="' + esc(current) + '" aria-label="' + esc(label) + '" title="Change status">' +
      opts.map(function (s) { return '<option value="' + esc(s) + '"' + (s === current ? ' selected' : '') + '>' + esc(s) + '</option>'; }).join('') + '</select>';
  };

  /* =================================================================
     Recruitment modules (Requirements, Candidates, Submissions, Clients)
     ================================================================= */
  var SUB_STATUSES = ['Submitted', 'Client Review', 'Shortlisted', 'Interview', 'Selected', 'Rejected', 'On Hold', 'Joined'];
  var REQ_STATUSES = ['Active', 'On Hold', 'Filled', 'Closed'];
  var CAND_STATUSES = ['New', 'Screening', 'Shortlisted', 'Submitted', 'Interview', 'Placed', 'Rejected', 'On Hold'];
  var titles = {
    requirements: { add: 'New Client Requirement', edit: 'Edit Requirement', addBtn: '+ Add Requirement', search: 'Search requirements by role, client or skill' },
    candidates: { add: 'Add Candidate', edit: 'Edit Candidate', addBtn: '+ Add Candidate', search: 'Search candidates by name, email, skill or requirement' },
    submissions: { add: 'Record Submission to Direct Client', edit: 'Edit Submission', addBtn: '+ Record Submission', search: 'Search submissions by candidate, requirement or client' },
    clients: { add: 'Add Client', edit: 'Edit Client', addBtn: '+ Add Client', search: 'Search clients by name, contact or notes' },
    placements: { add: 'Record Placement', edit: 'Edit Placement', addBtn: '+ Record Placement', search: 'Search placements by candidate, client or requirement' }
  };

  /* Row action icons (v1.6.5): inline SVG so no icon font has to be downloaded; title = hover tooltip. */
  var ICONS = {
    view: '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>',
    send: '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/>',
    share: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    interview: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M12 14v4M10 16h4"/>',
    'delete': '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/>',
    // v1.9.34: the remaining text actions in list rows are icons too (hover = title tooltip)
    cdb: '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 11v6c0 1.7 3.6 3 8 3 1 0 1.9-.1 2.8-.2"/><circle cx="18.5" cy="17.5" r="2.5"/><path d="m20.3 19.3 1.7 1.7"/>',
    addcand: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
    pipeline: '<rect x="3" y="3" width="5" height="18" rx="1"/><rect x="10" y="3" width="5" height="12" rx="1"/><rect x="17" y="3" width="4" height="8" rx="1"/>',
    copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    open: '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/>',
    off: '<path d="M18.4 6.6a9 9 0 1 1-12.8 0"/><path d="M12 2v10"/>'
  };
  function iconSvg(act) {
    return '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[act] + '</svg>';
  }
  function iconBtn(act, label, cls, attrs) {
    return '<button type="button" class="' + cls + '" data-act="' + act + '" title="' + label + '" aria-label="' + label + '"' + (attrs || '') + '>' + iconSvg(act) + '</button>';
  }
  /** v1.9.34: icon link (an <a>) with the same look and tooltip as the row icon buttons. */
  function iconLink(act, label, href, cls, attrs) {
    return '<a class="' + (cls || 'icon-btn') + '" href="' + esc(href) + '" title="' + label + '" aria-label="' + label + '"' + (attrs || '') + '>' + iconSvg(act) + '</a>';
  }
  ATS.iconBtn = iconBtn; ATS.iconLink = iconLink;

  /* ---------- v1.9.38: Administrator-only delete / bulk delete on the Email Log and Activity Logs ---------- */
  /** opts: url (ajax endpoint), one / many (nouns), label(row) -> short text for the confirm box.
      Returns { on, columns(cols) (adds the tick-box and delete columns), sync (call from onLoad), bind(table) }.
      Hidden for everyone but administrators; the server checks the role again on every delete. */
  ATS.logDelete = function (opts) {
    var on = !!(ATS.isAdmin && ATS.config && ATS.config.canDelete), table = null;
    var api = { on: on };
    api.columns = function (cols) {
      if (!on) return cols;
      return [{ cls: 'sel-cell', head: '<input type="checkbox" class="sel-all" aria-label="Select all rows on this page">',
        render: function (r) { return '<input type="checkbox" class="sel-row" value="' + esc(r.id) + '" aria-label="Select row"' + (table && table.selected[r.id] ? ' checked' : '') + '>'; } }]
        .concat(cols, [{ title: '', cls: 'actions-cell', render: function () { return '<div class="row-actions">' + iconBtn('delete', 'Delete', 'icon-btn danger') + '</div>'; } }]);
    };
    function ids() { return Object.keys(table.selected); }
    api.sync = function () {
      if (!on || !table) return;
      var n = ids().length, $rows = table.$el.find('.sel-row');
      $('#logBulkN').text(n); $('#logBulkBar').prop('hidden', n === 0);
      table.$el.find('.sel-all').prop('checked', $rows.length > 0 && $rows.filter(':checked').length === $rows.length);
    };
    function remove(list, text, $b) {
      ATS.confirm({ title: 'Delete ' + (list.length === 1 ? opts.one : list.length + ' ' + opts.many) + '?', text: text + ' This cannot be undone. The deletion is recorded in the activity log.' }).then(function (ok) {
        if (!ok) return;
        if ($b) ATS.busy($b, true);
        ATS.post(opts.url, { action: 'delete', ids: list.join(',') })
          .done(function (r) { ATS.toast(r.message); list.forEach(function (i) { delete table.selected[i]; }); table.load(); })
          .fail(function (x) { if (x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Could not delete.', 'error'); })
          .always(function () { if ($b) ATS.busy($b, false); api.sync(); });
      });
    }
    api.bind = function (t) {
      table = t; table.selected = {};
      if (!on) return;
      // A new search or filter starts a new selection (page changes and sorting keep it)
      var baseSet = table.set;
      table.set = function (p) { table.selected = {}; return baseSet.call(table, p); };
      $('<div class="bulk-bar" id="logBulkBar" hidden role="region" aria-label="Bulk actions"><span class="bulk-count"><b id="logBulkN">0</b> selected</span>' +
        '<button class="dangerbtn" data-logbulk="delete">Delete selected</button><button class="linkbtn" data-logbulk="clear">Clear selection</button></div>').insertBefore(table.$el);
      table.$el.on('change', '.sel-row', function () {
        if (this.checked) table.selected[this.value] = true; else delete table.selected[this.value];
        $(this).closest('tr').toggleClass('selected', this.checked); api.sync();
      });
      table.$el.on('change', '.sel-all', function () {
        var c = this.checked;
        table.$el.find('.sel-row').each(function () { this.checked = c; if (c) table.selected[this.value] = true; else delete table.selected[this.value]; $(this).closest('tr').toggleClass('selected', c); });
        api.sync();
      });
      table.$el.on('click', '[data-act=delete]', function () {
        var id = $(this).closest('tr').data('id');
        var row = ((table.data || {}).rows || []).filter(function (r) { return +r.id === +id; })[0];
        remove([String(id)], 'Delete ' + (row ? opts.label(row) : '#' + id) + '?');
      });
      $('#logBulkBar').on('click', '[data-logbulk]', function () {
        var list = ids();
        if ($(this).data('logbulk') === 'clear') { table.selected = {}; table.$el.find('.sel-row').prop('checked', false).closest('tr').removeClass('selected'); api.sync(); return; }
        if (list.length) remove(list, 'Delete the ' + list.length + ' selected ' + (list.length === 1 ? opts.one : opts.many) + '?', $(this));
      });
    };
    return api;
  };

  function rowActions(mod, cfg, r) {
    var h = iconBtn('view', 'View', 'icon-btn');
    if (mod === 'submissions' && cfg.can.edit) h += iconBtn('send', 'Email profile to client', 'icon-btn') + iconBtn('interview', 'Schedule interview', 'icon-btn');
    if (mod === 'clients' && cfg.can.edit) h += iconBtn('share', 'Client status link', 'icon-btn');
    if (cfg.can.edit) h += iconBtn('edit', 'Edit', 'icon-btn');
    if (cfg.can['delete']) h += iconBtn('delete', 'Delete', 'icon-btn danger');
    if (mod === 'requirements' && ATS.can('candidate_database', 'view')) {
      h += iconLink('cdb', 'Search the Candidate Database for this requirement', ATS.url('modules/candidate-database/index.php?requirement=' + r.id), 'icon-btn');
    }
    if (mod === 'requirements' && ATS.candidateConfig) {
      // v1.9.14: new tracker entry for this requirement + client submission, in a pop-up on this page
      h += iconBtn('addcand', 'Add a candidate to this requirement and create the client submission', 'icon-btn primary-icon add-cand-btn');
    }
    if (mod === 'requirements' && ATS.can('submissions', 'view') && +r.submission_count > 0) {
      h += iconLink('pipeline', 'Pipeline board of this requirement', ATS.url('modules/submissions/board.php?requirement=' + r.id), 'icon-btn');
    }
    h = '<span class="row-links' + (mod === 'requirements' ? ' row-links-grid' : '') + '">' + h + '</span>';
    return '<div class="row-actions">' + h + '</div>';
  }

  /* v1.9.29: Mandatory Certification is plain text again; a value saved with the v1.9.25 editor shows as one line */
  ATS.plainCert = function (v) {
    if (!v) return '';
    var s = String(v);
    if (ATS.Rich && ATS.Rich.isHtml(s)) s = ATS.Rich.text(s).split(/\n+/).map(function (x) { return x.replace(/^\s*(•|\d+[.)])\s*/, '').trim(); }).filter(Boolean).join(', ');
    return s.trim();
  };

  /* v1.9.19: Recruiter, Role and Job Role stand out everywhere (blue role badge, purple recruiter badge) */
  ATS.roleHL = function (t) { return t ? '<span class="role-hl" title="Role">' + esc(t) + '</span>' : ''; };
  ATS.recHL = function (n, extra) { return n ? '<span class="rec-hl" title="Recruiter">' + esc(n) + (extra || '') + '</span>' : '<span class="rec-hl none">Unassigned</span>'; };

  /** Column definitions per module (same columns as the prototype tables, plus actions). */
  ATS.columnsFor = function (mod, cfg, compact) {
    var cols = {
      requirements: [
        { title: 'Requirement', sort: 'code', render: function (r) {
          // v1.9.13: the client's own Requirement ID under the job title, when saved
          return '<b>' + esc(r.req_code) + '</b><br>' + ATS.roleHL(r.title) + (r.client_req_id ? '<br><span class="info" title="Client Requirement ID">Client ID: ' + esc(r.client_req_id) + '</span>' : '');
        } },
        { title: 'Submit To', sort: 'client', render: function (r) { return '<span class="pill">' + esc(r.client_name) + '</span>'; } },
        { title: 'End Client', sort: 'end_client', render: function (r) { return esc(r.end_client_name || '—'); } },
        { title: 'Payroll Company', sort: 'payroll', render: function (r) { return esc(r.payroll_name || '—'); } },
        { title: 'Location', sort: 'location', render: function (r) {
          // v1.9.22: the Shift (when set) under the location
          return ((esc(r.location) + (r.work_mode ? (r.location ? ' · ' : '') + esc(r.work_mode) : '')) || '<span class="muted">—</span>') +
            (r.shift ? '<br><span class="info" title="Shift">' + esc(r.shift) + '</span>' : '');
        } },
        { title: 'Certification', sort: 'certification', render: function (r) {
          // v1.9.25: may be formatted text now; the list shows it as plain text, shortened
          var c = ATS.plainCert(r.certification).replace(/\s+/g, ' ');
          if (!c) return '<span class="muted">—</span>';
          return c.length > 120 ? '<span title="' + esc(c) + '">' + esc(c.slice(0, 117)) + '…</span>' : esc(c);
        } },
        { title: 'Recruiters', sort: 'recruiter', render: function (r) {
          var list = r.recruiters || [];
          if (!list.length) return ATS.recHL('') + ATS.emailBadge(r);
          return list.map(function (u) { return ATS.recHL(u.name, u.status === 'inactive' ? ' (inactive)' : ''); }).join('') + ATS.emailBadge(r);
        } },
        { title: 'Created', sort: 'created', cls: 'date-cell', render: function (r) { return ATS.createdCell(r.created_at); } },
        // v1.9.30: last edit (Edit form, inline status, bulk change); "—" when never updated. Sorting it = latest activity first.
        { title: 'Updated', sort: 'updated', cls: 'date-cell', render: function (r) { return ATS.createdCell(r.last_updated_at); } },
        { title: 'Status', sort: 'status', cls: 'status-cell', render: function (r) {
          // v1.9.12: users with Edit on requirements change the status right here (saved by AJAX, no page reload)
          if (!cfg.can.edit) return ATS.statusTag(r.status);
          return ATS.statusSelect('data-rstatus', r.id, r.status, (cfg.statuses && cfg.statuses.length) ? cfg.statuses : REQ_STATUSES, 'Requirement status for ' + (r.req_code || ''));
        } }
      ],
      candidates: [
        { title: 'Candidate', sort: 'name', render: function (r) {
          return '<b>' + esc(r.full_name) + '</b><br><span class="info">' + esc(r.cand_code) + (r.sourced_on ? ' · ' + ATS.fmtDate(r.sourced_on) : '') + (r.has_resume ? ' · 📄 resume' : '') + '</span>' +
            (r.current_company ? '<br><span class="info">' + esc(r.current_company) + '</span>' : '') +
            (r.resume_snippet ? '<div class="resume-hit" title="Found in the resume">📄 ' + esc(r.resume_snippet) + '</div>' : '');
        } },
        { title: 'Role', sort: 'requirement', render: function (r) {
          return r.requirement_code ? ATS.reqLink(r.requirement_code, cfg.reqLink) + '<br>' + ATS.roleHL(r.requirement_title) + '' +
            (r.client_name ? '<br><span class="pill" title="Submit To (from the requirement)">' + esc(r.client_name) + '</span>' : '') : '<span class="muted">—</span>';
        } },
        { title: 'Experience', sort: 'experience', render: function (r) { return esc(r.experience); } },
        // v1.9.16: Created date (record created_at, DD-MM-YYYY) in place of Certification; Certification stays in the form and the record view
        { title: 'Created Date', sort: 'created', cls: 'date-cell', render: function (r) { return ATS.dmyCell(r.created_at); } },
        { title: 'Availability', sort: 'notice', render: function (r) { return esc(r.notice_period); } },
        { title: 'Status', sort: 'status', cls: 'status-cell', render: function (r) {
          // v1.9.16: users with Edit on candidates change the status right here (saved by AJAX, no page reload)
          if (!cfg.can.edit) return ATS.statusTag(r.status);
          return ATS.statusSelect('data-cstatus', r.id, r.status, (cfg.statuses && cfg.statuses.length) ? cfg.statuses : CAND_STATUSES, 'Candidate status for ' + (r.cand_code || ''));
        } },
        { title: 'Recruiter', sort: 'recruiter', render: function (r) { return ATS.recHL(r.recruiter_name); } },
        { title: 'Contact', sort: 'contacted', cls: 'contact-cell', render: function (r) {
          return ATS.contactButtons({ id: r.id, name: r.full_name, phone: r.phone, email: r.email, role: r.requirement_title }) +
            '<div class="last-contact" data-lastc="' + esc(r.id) + '">' + ATS.lastContact(r.last_contacted_at, r.last_contact_channel, r.last_contacted_by_name) + '</div>';
        } }
      ],
      // v1.9.33: Requirement IDs on Submissions and Placements (list + View) open Requirements in a new tab (ATS.reqLink)
      submissions: [
        { title: 'Candidate', sort: 'candidate', render: function (r) {
          return '<b>' + esc(r.candidate_name) + '</b><br><span class="info">' + esc(r.sub_code) + '</span>' +
            ATS.contactButtons({ id: r.candidate_id, name: r.candidate_name, phone: r.candidate_phone, email: r.candidate_email, role: r.requirement_title });
        } },
        { title: 'Requirement', sort: 'requirement', render: function (r) { return ATS.reqLink(r.requirement_code, ATS.can('requirements', 'view')) + '<br>' + ATS.roleHL(r.requirement_title) + ''; } },
        { title: 'Submitted To', sort: 'client', render: function (r) { return '<span class="pill">' + esc(r.client_name) + '</span>'; } },
        { title: 'End Client', sort: 'end_client', render: function (r) { return esc(r.end_client_name || '—'); } },
        // v1.9.26: date (and time) the profile was submitted to the client
        { title: 'Submitted Date', sort: 'submitted', cls: 'date-cell', render: function (r) { return ATS.createdCell(r.submitted_at); } },
        { title: 'Status', sort: 'status', cls: 'status-cell', render: function (r) {
          if (!cfg.can.edit) return ATS.statusTag(r.status);
          return ATS.statusSelect('data-status', r.id, r.status, SUB_STATUSES, 'Submission status for ' + (r.sub_code || '')); // v1.9.14: same style as Requirements
        } },
        { title: 'Next Follow-up', sort: 'followup', render: function (r) {
          var due = r.followup_date && r.followup_date <= new Date().toISOString().slice(0, 10) && ['Rejected', 'Joined'].indexOf(r.status) === -1;
          return (r.followup_date ? '<span class="' + (due ? 'danger' : '') + '">' + ATS.fmtDate(r.followup_date) + '</span>' : '<span class="muted">—</span>') +
            (r.next_interview ? '<br>' + nextInterview(r.next_interview) : '');
        } },
        { title: 'Recruiter', sort: 'recruiter', render: function (r) { return ATS.recHL(r.recruiter_name); } }
      ],
      clients: [
        { title: 'Client', sort: 'name', render: function (r) { return '<b>' + esc(r.name) + '</b>' + (r.location ? '<br><span class="info">' + esc(r.location) + '</span>' : ''); } },
        { title: 'Relationship', sort: 'type', render: function (r) { return '<span class="' + (r.type === 'Direct Client' ? 'pill' : 'tag') + '">' + esc(r.type) + '</span>'; } },
        { title: 'Contact', sort: 'contact', render: function (r) {
          // v1.9.4: primary email / phone, plus how many more are saved
          var more = function (list) { return list && list.length > 1 ? ' <span class="tag grey" title="' + esc(list.slice(1).join(', ')) + '">+' + (list.length - 1) + '</span>' : ''; };
          return esc(r.contact_person || '') + (r.email ? '<br><span class="info">' + esc(r.email) + '</span>' + more(r.emails) : '') +
            (r.phone ? '<br><span class="info">' + esc(r.phone) + '</span>' + more(r.phones) : '') || '<span class="muted">—</span>';
        } },
        { title: 'Requirements', render: function (r) { return esc(r.requirement_count); } },
        { title: 'Notes', render: function (r) { return '<span class="muted">' + esc((r.notes || '').slice(0, 140)) + ((r.notes || '').length > 140 ? '…' : '') + '</span>'; } },
        { title: 'Status', sort: 'status', render: function (r) { return ATS.statusTag(r.status); } }
      ],
      placements: [
        { title: 'Candidate', sort: 'candidate', render: function (r) { return '<b>' + esc(r.candidate_name) + '</b><br><span class="info">' + esc(r.plc_code) + ' · ' + esc(r.sub_code) + '</span>'; } },
        { title: 'Client / Requirement', sort: 'client', render: function (r) { return '<span class="pill">' + esc(r.client_name) + '</span><br><span class="info">' + ATS.reqLink(r.requirement_code, ATS.can('requirements', 'view')) + '</span> ' + ATS.roleHL(r.requirement_title) + ''; } },
        { title: 'Start', sort: 'start', cls: 'date-cell', render: function (r) { return ATS.fmtDate(r.start_date) + (r.end_date ? '<br><span class="info">to ' + ATS.fmtDate(r.end_date) + '</span>' : ''); } },
        { title: 'Bill rate', sort: 'bill', cls: 'num', render: function (r) { return ATS.money(r.bill_rate, r.currency) + '<br><span class="info">' + esc(r.rate_type) + '</span>'; } },
        { title: 'Pay rate', cls: 'num', render: function (r) { return r.pay_rate != null ? ATS.money(r.pay_rate, r.currency) : '<span class="muted">—</span>'; } },
        { title: 'Margin', sort: 'margin', cls: 'num', render: function (r) {
          return '<b class="' + (+r.margin < 0 ? 'danger' : '') + '">' + ATS.money(r.margin, r.currency) + '</b>' + (r.margin_pct != null ? '<br><span class="info">' + esc(r.margin_pct) + '%</span>' : '');
        } },
        { title: 'Status', sort: 'status', render: function (r) { return ATS.statusTag(r.status); } },
        { title: 'Recruiter', sort: 'recruiter', render: function (r) { return ATS.recHL(r.recruiter_name); } }
      ]
    }[mod];
    if (mod === 'requirements') cols[0].cls = 'card-head';
    cols.push({ title: '', cls: 'actions-cell', render: function (r) { return rowActions(mod, cfg, r); } });
    return cols;
  };

  /* ---------- form building (mirrors the prototype's schemas) ---------- */
  function optionList(items, selected, valueKey, labelFn, blank) {
    var h = blank !== undefined ? '<option value="">' + esc(blank) + '</option>' : '';
    return h + items.map(function (it) {
      var v = it[valueKey];
      return '<option value="' + esc(v) + '"' + (String(v) === String(selected == null ? '' : selected) ? ' selected' : '') + '>' + esc(labelFn(it)) + '</option>';
    }).join('');
  }

  /* v1.9.4: several phone numbers / email addresses with one primary (Clients) */
  var CF_TEXT = { phone: { add: 'Add Phone Number', one: 'phone number', ph: 'e.g. +91 98765 43210', type: 'tel', mode: 'tel' },
                  email: { add: 'Add Email Address', one: 'email address', ph: 'e.g. hiring@client.com', type: 'email', mode: 'email' } };
  var CF_PLUS = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
  var CF_X = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
  function contactRow(f, value, primary) {
    var t = CF_TEXT[f.kind], n = esc(f.name);
    return '<div class="cf-row">' +
      '<input type="' + t.type + '" inputmode="' + t.mode + '" name="' + n + '_list[]" value="' + esc(value || '') + '" maxlength="' + (f.max || 190) + '" placeholder="' + esc(t.ph) + '" autocomplete="off" aria-label="' + esc(f.label) + '">' +
      '<label class="cf-primary" title="Use this ' + t.one + ' as the primary one"><input type="radio" name="' + n + '_primary" value="0"' + (primary ? ' checked' : '') + '> Primary</label>' +
      '<button type="button" class="icon-btn danger cf-remove" title="Remove this ' + t.one + '" aria-label="Remove this ' + t.one + '">' + CF_X + '</button>' +
      '</div>';
  }
  function contactsField(f, row) {
    var vals = row ? (f.kind === 'email' ? row.emails : row.phones) || (row[f.name] ? [row[f.name]] : []) : [];
    if (!vals.length) vals = [''];
    return '<div class="wide contacts-field" data-field="' + esc(f.name) + '" data-kind="' + esc(f.kind) + '">' +
      '<span class="cf-label">' + esc(f.label) + (vals.length > 1 ? 's' : '') + '</span>' +
      '<div class="cf-rows">' + vals.map(function (v, i) { return contactRow(f, v, i === 0); }).join('') + '</div>' +
      '<button type="button" class="link cf-add" data-kind="' + esc(f.kind) + '">' + CF_PLUS + ' ' + CF_TEXT[f.kind].add + '</button></div>';
  }
  /** Keeps the radio values / error anchors in step with the row order, and one primary checked. */
  function contactsRenumber($box) {
    var name = $box.data('field'), $rows = $box.find('.cf-row');
    $rows.each(function (i) {
      $(this).attr('data-field', name + '_list.' + i).find('input[type=radio]').val(i);
    });
    if (!$rows.find('input[type=radio]:checked').length) $rows.first().find('input[type=radio]').prop('checked', true);
    $rows.find('.cf-remove, .cf-primary').toggle($rows.length > 1); // one value is the primary by itself
    $box.find('.cf-add').toggle($rows.length < 10);
  }
  $(document).on('click', '.contacts-field .cf-add', function () {
    var $box = $(this).closest('.contacts-field');
    var f = { name: $box.data('field'), kind: $box.data('kind'), max: $box.data('kind') === 'email' ? 190 : 40, label: $box.find('.cf-label').text() };
    var $row = $(contactRow(f, '', false)).appendTo($box.find('.cf-rows'));
    contactsRenumber($box);
    $row.find('input').first().trigger('focus');
  });
  $(document).on('input', '.contacts-field .cf-row input', function () {
    $(this).closest('.cf-row').removeClass('invalid').find('.field-error').remove();
  });
  $(document).on('click', '.contacts-field .cf-remove', function () {
    var $box = $(this).closest('.contacts-field');
    $(this).closest('.cf-row').remove();
    contactsRenumber($box);
  });
  /** Browser-side check before saving (the server checks again). Returns {field: message}. */
  ATS.checkContacts = function ($form) {
    var errors = {};
    $form.find('.contacts-field').each(function () {
      var $box = $(this), name = $box.data('field'), kind = $box.data('kind'), seen = {}, label = kind === 'email' ? 'Email' : 'Phone';
      $box.find('.cf-row input:not([type=radio])').each(function (i) {
        var v = $.trim(this.value), key, problem = '';
        if (!v) return;
        if (kind === 'email') {
          key = v.toLowerCase();
          if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) problem = label + ' ' + (i + 1) + ' must be a valid email address.';
        } else {
          key = v.replace(/\D+/g, '');
          if (!/^\+?[0-9][0-9 ()\/.\-]*$/.test(v)) problem = label + ' ' + (i + 1) + ' may contain only digits, spaces, + ( ) - . and /.';
          else if (key.length < 7 || key.length > 15) problem = label + ' ' + (i + 1) + ' must have 7 to 15 digits.';
          if (key.length === 12 && key.indexOf('91') === 0) key = key.slice(2); else if (key.length === 11 && key[0] === '0') key = key.slice(1);
        }
        if (!problem && seen[key]) problem = label + ' ' + (i + 1) + ' is the same as ' + label + ' ' + seen[key] + '.';
        if (problem) errors[name + '_list.' + i] = problem; else seen[key] = i + 1;
      });
    });
    return errors;
  };

  function buildField(f, val, lk, mod, row) {
    if (f.type === 'contacts') return contactsField(f, row);
    var req = f.required ? ' required' : '';
    var star = f.required ? ' <span class="req">*</span>' : '';
    var name = esc(f.name), input;
    switch (f.type) {
      case 'richtext': // v1.9.11: TinyMCE editor (ATS.Rich.attach); a <div>, not a <label>, so clicks in the toolbar stay in the editor
        var cls0 = f.wide ? 'wide' : (f.col ? 'col-' + f.col : '');
        return (f.section ? '<h4 class="wide form-group-title">' + esc(f.section) + '</h4>' : '') +
          '<div class="rich-field ' + cls0 + '" data-field="' + name + '"><span class="rf-label">' + esc(f.label) + star + '</span>' +
          '<textarea name="' + name + '" data-rich data-height="' + esc(f.height || 240) + '" rows="' + Math.round((f.height || 240) / 24) + '"' +
          (f.placeholder ? ' placeholder="' + esc(f.placeholder) + '"' : '') + '>' + esc(ATS.Rich ? ATS.Rich.toEditor(val) : val) + '</textarea>' +
          (name === 'job_description' ? '<span class="hint">Paste from Word, ChatGPT or an email: headings, bullets, numbering and tables are kept. ' +
            'Use <b>Paste as text</b> (the T button) to drop the formatting, or the ⛶ button for full screen.</span>' : '') + '</div>';
      case 'textarea': input = '<textarea name="' + name + '" rows="' + (f.rows || 3) + '"' + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.placeholder ? ' placeholder="' + esc(f.placeholder) + '"' : '') + req + '>' + esc(val) + '</textarea>'; break;
      case 'select': input = '<select name="' + name + '"' + req + '>' +
        // v1.9.22: optional lists (e.g. Shift) start with an empty "not specified" choice
        (f.blank ? '<option value=""' + (val ? '' : ' selected') + '>' + esc(f.blank) + '</option>' : '') + f.options.map(function (o) { return '<option' + (o === (val || f['default']) ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>'; break;
      case 'date': input = '<input type="date" name="' + name + '" value="' + esc(val) + '"' + (name === 'dob' ? ' max="' + new Date(Date.now() - 15 * 365.25 * 864e5).toISOString().slice(0, 10) + '"' : '') + '>'; break;
      case 'pan': input = '<input name="' + name + '" value="' + esc(val) + '" maxlength="10" autocomplete="off" spellcheck="false" style="text-transform:uppercase"' + (f.placeholder ? ' placeholder="' + esc(f.placeholder) + '"' : '') + '>'; break;
      case 'email': input = '<input type="email" name="' + name + '" value="' + esc(val) + '"' + (f.max ? ' maxlength="' + f.max + '"' : '') + req + '>'; break;
      case 'checkbox':
        return '<label class="check wide" data-field="' + name + '"><input type="checkbox" name="' + name + '" value="1"' + (+val ? ' checked' : '') + '> <span>' + esc(f.label) + '</span></label>';
      case 'client':
        if (val == null && !row && lk.defaults && lk.defaults[f.name] != null) val = lk.defaults[f.name];
        if (val == null && !row) { var first = (lk.clients || []).filter(function (c) { return c.type === f.client_type && c.status === 'Active'; })[0]; val = first ? first.id : ''; }
        input = '<select name="' + name + '"' + req + '>' + optionList((lk.clients || []).filter(function (c) { return c.status === 'Active' || String(c.id) === String(val); }), val, 'id', function (c) { return c.name + ' (' + c.type + ')'; }, f.required ? undefined : '— None —') + '</select>'; break;
      case 'jdsource': // v1.9.8: no radio switch any more; the server sets this from whether a file is attached
        return '<input type="hidden" name="jd_source" value="' + esc(val || 'text') + '" data-field="' + name + '">';
      case 'jdfile': // v1.9.6: the client's JD as PDF, DOC or DOCX
        input = '<input type="file" name="jd_file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">' +
          '<span class="hint">PDF, DOC or DOCX, up to ' + (ATS.config && ATS.config.resumeMaxMb || 5) + ' MB. Optional. If the job description box is empty, the file\'s text fills it so search and the job post preview keep working.</span>' +
          (row && row.has_jd_file ? '<span class="hint">Current: ' + ATS.jdLinks(row) + ' · <label class="check" style="display:inline-flex"><input type="checkbox" name="remove_jd_file" value="1"> remove</label></span>' : '');
        break;
      case 'samplefiles': // v1.9.58: several sample resumes, shown as removable chips (files are sent with the save)
        return ATS.sampleField(f, row);
      case 'users':
        var all = lk.users || [], chosen = (row && row.recruiter_ids) ? row.recruiter_ids.map(Number) : [];
        if (!ATS.seesAll) {
          var names = row ? (row.recruiters || []).map(function (u) { return u.name; }).join(', ') : ATS.me.name;
          return '<div class="wide" data-field="' + name + '">' + esc(f.label) + '<div class="hint" style="margin-top:6px">' + esc(names || 'Unassigned') + ' · only managers can change the recruiters.</div></div>';
        }
        // Keep currently assigned users that are no longer active, so saving does not drop them silently
        (row && row.recruiters || []).forEach(function (u) { if (!all.some(function (a) { return +a.id === +u.id; })) all = all.concat([{ id: u.id, full_name: u.name + ' (inactive)' }]); });
        input = '<div class="multi-pick">' + (all.length > 6 ? '<input type="search" class="mp-search" placeholder="Search recruiters" aria-label="Search recruiters">' : '') +
          '<div class="mp-list" role="group" aria-label="' + esc(f.label) + '">' + all.map(function (u) {
            return '<label class="check mp-item"><input type="checkbox" name="' + name + '[]" value="' + esc(u.id) + '"' + (chosen.indexOf(+u.id) !== -1 ? ' checked' : '') + '> <span>' + esc(u.full_name) + '</span></label>';
          }).join('') + '</div><span class="hint"><b class="mp-count">' + chosen.length + '</b> selected · every selected recruiter is emailed when the requirement is saved; newly added recruiters get an "assigned" email, existing ones an "updated" email.</span></div>';
        return '<div class="wide" data-field="' + name + '">' + esc(f.label) + input + '</div>';
      case 'user':
        var users = lk.users || [];
        if (!ATS.seesAll) { input = '<select name="' + name + '">' + optionList(users, ATS.me.id, 'id', function (u) { return u.full_name; }) + '</select>'; break; }
        var keep = '';
        if (f.recruiter && row && val && !users.some(function (u) { return String(u.id) === String(val); })) {
          keep = '<option value="' + esc(val) + '" selected>' + esc(row.recruiter_name || '#' + val) + ' (inactive, keep current)</option>';
        }
        input = '<select name="' + name + '">' + optionList(users, keep ? '' : val, 'id', function (u) { return u.full_name; }, 'Unassigned').replace('</option>', '</option>' + keep) + '</select>' +
          (f.recruiter ? '<span class="hint">The recruiter is emailed when the requirement is saved, updated or reassigned.</span>' : ''); break;
      case 'requirement':
        input = '<select name="' + name + '"' + req + '>' + optionList(lk.requirements || [], val, 'id', function (r) { return r.req_code + ' — ' + r.title + (r.status !== 'Active' ? ' (' + r.status + ')' : ''); }, f.required ? 'Choose a requirement' : '— Not linked —') + '</select>'; break;
      case 'candidate':
        input = '<select name="' + name + '"' + req + '>' + optionList(lk.candidates || [], val, 'id', function (c) { return c.full_name + ' (' + c.cand_code + ')'; }, 'Choose a candidate') + '</select>'; break;
      case 'submission': // v1.9 placements: Selected / Joined submissions without a placement (the current one stays)
        if (row) { input = '<input type="hidden" name="' + name + '" value="' + esc(val) + '"><div class="hint" style="margin-top:6px"><b>' + esc(row.candidate_name) + '</b> · ' + esc(row.sub_code) + ' · ' + esc(row.requirement_code) + ' · ' + esc(row.client_name) + '</div>'; break; }
        var subs = (lk.submissions || []).filter(function (s) { return !s.placement_id || String(s.id) === String(val); });
        input = '<select name="' + name + '"' + req + '>' + optionList(subs, val, 'id', function (s) { return s.candidate_name + ' — ' + s.req_code + ' ' + s.title + ' · ' + s.client_name + ' (' + s.status + ')'; },
          subs.length ? 'Choose a submission' : 'No Selected or Joined submission without a placement') + '</select>'; break;
      case 'money':
        input = '<input name="' + name + '" value="' + esc(val == null ? '' : String(+val)) + '" inputmode="decimal" autocomplete="off"' + (f.placeholder ? ' placeholder="' + esc(f.placeholder) + '"' : '') + req + '>'; break;
      case 'file':
        input = '<input type="file" name="resume" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">' +
          '<span class="hint">PDF, DOC or DOCX, up to ' + (ATS.config && ATS.config.resumeMaxMb || 5) + ' MB.' + '</span>' +
          (row && row.has_resume ? '<span class="hint">Current: <a href="' + ATS.url('ajax/resume.php?id=' + row.id) + '">' + esc(row.resume_original || 'resume') + '</a> · <label class="check" style="display:inline-flex"><input type="checkbox" name="remove_resume" value="1"> remove</label></span>' : '');
        break;
      default:
        var list = f.suggest ? ' list="dl_' + name + '"' : '';
        if (f.name === 'certification' && mod === 'requirements') val = ATS.plainCert(val); // v1.9.29: old editor HTML -> plain text
        input = '<input name="' + name + '" value="' + esc(val) + '"' + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.placeholder ? ' placeholder="' + esc(f.placeholder) + '"' : '') + req + list + ' autocomplete="off">' +
          (f.suggest ? '<datalist id="dl_' + name + '">' + f.suggest.map(function (s) { return '<option value="' + esc(s) + '">'; }).join('') + '</datalist>' : '');
    }
    if (f.sensitive && !ATS.seesAll) {
      // v1.9.2: DOB / PAN are shown only to HR Director accounts; others may enter or replace them
      var saved = row && row['has_' + f.name];
      input += '<span class="hint">' + (saved ? '🔒 Saved' + (row.pan_masked && f.name === 'pan_number' ? ' (' + esc(row.pan_masked) + ')' : '') + ', hidden. Leave empty to keep it, or enter a new value.'
        : '🔒 Only HR Director accounts can see this after saving.') + '</span>';
    }
    var cls = f.wide ? 'wide' : (f.col ? 'col-' + f.col : '');
    return (f.section ? '<h4 class="wide form-group-title">' + esc(f.section) + '</h4>' : '') +
      '<label class="' + cls + '" data-field="' + name + '">' + esc(f.label) + star + input + '</label>';
  }

  /** v1.9.6: "View" (PDF only) and "Download" links for a requirement's client JD file. */
  /* ---------- v1.9.58: Sample resumes (requirements) ----------
     Chosen files wait in box._files and show as chips with an x; saving sends them as sample_resumes[].
     Saved files show as chips too: their x adds remove_sample_ids[] (removed when the form is saved). */
  var SF_EXT = ['pdf', 'doc', 'docx'];
  var SF_DOC = '<svg class="sf-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h6"/></svg>';
  ATS.fileSize = function (b) {
    b = +b || 0;
    return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  };
  ATS.sampleLinks = function (s) {
    var u = 'ajax/sample-resume.php?id=' + encodeURIComponent(s.id), pdf = /\.pdf$/i.test(s.name || '');
    return (pdf ? '<a href="' + ATS.url(u + '&view=1') + '" target="_blank" rel="noopener">View</a> · ' : '') + '<a href="' + ATS.url(u) + '">Download</a>';
  };
  function sampleChip(name, size, cls, attrs, link) {
    var label = link ? '<a class="sf-name" href="' + link + '" target="_blank" rel="noopener" title="' + esc(name) + '">' + esc(name) + '</a>'
      : '<span class="sf-name" title="' + esc(name) + '">' + esc(name) + '</span>';
    return '<span class="sf-chip ' + cls + '"' + attrs + '>' + SF_DOC + label + '<small>' + esc(ATS.fileSize(size)) + '</small>' +
      '<button type="button" class="sf-x" title="Remove ' + esc(name) + '" aria-label="Remove ' + esc(name) + '">&times;</button></span>';
  }
  ATS.sampleField = function (f, row) {
    var saved = (row && row.sample_resumes) || [];
    var max = (ATS.config && ATS.config.samplesMax) || 20, each = (ATS.config && ATS.config.resumeMaxMb) || 5;
    return '<div class="wide sample-field" data-field="' + esc(f.name) + '">' +
      '<span class="sf-label">' + esc(f.label) + '</span>' +
      '<div class="sf-chips">' + saved.map(function (x) {
        var pdf = /\.pdf$/i.test(x.name || ''), u = 'ajax/sample-resume.php?id=' + encodeURIComponent(x.id);
        return sampleChip(x.name, x.size, 'is-saved', ' data-id="' + esc(x.id) + '"', ATS.url(u + (pdf ? '&view=1' : '')));
      }).join('') + '</div>' +
      '<label class="sf-add"><input type="file" class="sf-input" multiple accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">' +
      '<span class="sf-btn">+ Add sample resumes</span></label>' +
      '<span class="hint">Choose one or more files (hold Ctrl or Shift to pick several). PDF, DOC or DOCX, up to ' + each + ' MB each, ' + max +
      ' files per requirement. Click &times; on a file to take it off before saving. Files are saved when you save the requirement.</span></div>';
  };
  function sampleRefresh($box) {
    var box = $box[0], files = box._files || [];
    $box.find('.sf-chip.is-new').remove();
    $box.find('.sf-chips').append(files.map(function (file, i) { return sampleChip(file.name, file.size, 'is-new', ' data-key="' + i + '"'); }).join(''));
    $box.toggleClass('has-files', $box.find('.sf-chip').length > 0);
  }
  $(document).on('change', '.sample-field .sf-input', function () {
    var $box = $(this).closest('.sample-field'), box = $box[0], files = box._files || (box._files = []);
    var max = (ATS.config && ATS.config.samplesMax) || 20, each = ((ATS.config && ATS.config.resumeMaxMb) || 5) * 1048576, problems = [];
    Array.prototype.forEach.call(this.files || [], function (file) {
      var ext = (file.name.split('.').pop() || '').toLowerCase();
      if (SF_EXT.indexOf(ext) === -1) return problems.push(file.name + ' is not a PDF, DOC or DOCX file.');
      if (file.size > each) return problems.push(file.name + ' is ' + ATS.fileSize(file.size) + '; the limit is ' + (each / 1048576) + ' MB.');
      if (files.some(function (x) { return x.name === file.name && x.size === file.size; })) return; // already in the list
      if ($box.find('.sf-chip').length + files.length - $box.find('.sf-chip.is-new').length >= max) return problems.push(file.name + ' was not added: up to ' + max + ' sample resumes per requirement.');
      files.push(file);
    });
    this.value = ''; // the same file can be chosen again after removing it
    $box.removeClass('invalid').find('.field-error').remove();
    if (problems.length) $box.addClass('invalid').append($('<span class="field-error"></span>').text(problems.join(' ')));
    sampleRefresh($box);
  });
  $(document).on('click', '.sample-field .sf-x', function () {
    var $chip = $(this).closest('.sf-chip'), $box = $chip.closest('.sample-field'), box = $box[0];
    if ($chip.is('[data-id]')) {
      $box.append('<input type="hidden" name="remove_sample_ids[]" value="' + esc($chip.attr('data-id')) + '">');
      $chip.remove();
    } else {
      (box._files || []).splice(+$chip.attr('data-key'), 1);
    }
    $box.removeClass('invalid').find('.field-error').remove();
    sampleRefresh($box);
  });
  /** Adds the chosen sample resumes to a FormData. Returns an error message when all files together are over the server limit. */
  ATS.appendSamples = function (fd, $form) {
    var total = 0, limit = ((ATS.config && ATS.config.postMaxMb) || 12) * 1048576;
    fd.delete('sample_resumes[]');
    $form.find('.sample-field').each(function () {
      (this._files || []).forEach(function (file) { total += file.size; fd.append('sample_resumes[]', file, file.name); });
    });
    return total > limit * 0.95 ? 'The chosen files are ' + ATS.fileSize(total) + ' together; the server accepts about ' + Math.floor(limit / 1048576) +
      ' MB per save. Save with fewer files, then edit the requirement and add the rest.' : '';
  };

  ATS.jdLinks = function (r) {
    var name = r.jd_original || 'client JD', pdf = /\.pdf$/i.test(name), u = 'ajax/jd.php?id=' + encodeURIComponent(r.id);
    return '<b>' + esc(name) + '</b> · ' + (pdf ? '<a href="' + ATS.url(u + '&view=1') + '" target="_blank" rel="noopener">View</a> · ' : '') +
      '<a href="' + ATS.url(u) + '">Download</a>';
  };

  /** Opens the add/edit modal for a recruitment module. */
  ATS.openForm = function (cfg, row, onSaved, preset, opts) {
    var mod = cfg.module;
    opts = opts || {};
    var dlg = document.getElementById('modal');
    ATS.get('ajax/crud.php', { module: mod, action: 'lookups' }).done(function (lk) {
      ATS._users = lk.users;
      $('#modalTitle').text(opts.title || (row ? titles[mod].edit + ' · ' + (row.req_code || row.cand_code || row.plc_code || row.sub_code || row.name) : titles[mod].add));
      if (opts.requirement && !(lk.requirements || []).some(function (x) { return String(x.id) === String(opts.requirement.id); })) {
        (lk.requirements = lk.requirements || []).push(opts.requirement); // e.g. an On Hold requirement missing from the list
      }
      var html = cfg.fields.map(function (f) {
        var val = row ? row[f.name] : (preset && preset[f.name] != null ? preset[f.name] : (f['default'] != null ? f['default'] : null));
        if (f.name === 'submit_direct' && row) val = row.client_type === 'End Client' ? 1 : 0;
        return buildField(f, val, lk, mod, row);
      }).join('');
      if (mod === 'submissions') html = '<div class="wide notice" id="routeInfo" style="margin:0"></div>' + html;
      if (mod === 'placements') html += '<div class="wide notice plc-margin" id="plcMargin"></div>';
      if (mod === 'candidates') html = html.replace('<span class="hint">PDF, DOC or DOCX', '<span class="hint" id="resumeParseNote">Choosing a resume fills in the empty fields from it. PDF, DOC or DOCX');
      var isReq = mod === 'requirements';
      // v1.9.8: the JD text box shows its own title again (the v1.9.6 radio buttons are gone)
      // v1.6.6: Requirements use a 4-column grid, a wider dialog, "Save Requirement" and "Preview Job Post"
      if (ATS.Rich) ATS.Rich.detach('#formFields'); // v1.9.11: editors of the previous form
      $('#formFields').toggleClass('req-grid', isReq).html(html);
      $(dlg).toggleClass('req-dialog', isReq);
      $('#formSave').text(opts.saveLabel || (isReq ? 'Save Requirement' : 'Save')).prop('disabled', false);
      $('#formPreview').remove();
      if (isReq) {
        $('<button type="button" class="secondary" id="formPreview">Preview Job Post</button>').insertBefore('#formSave')
          .on('click', function () { if (ATS.Rich) ATS.Rich.save(); ATS.previewJobPost(ATS.formValues(document.getElementById('entryForm'))); });
      }
      $('#formAlert').addClass('hidden');
      var $form = $('#entryForm');
      $form.find('.contacts-field').each(function () { contactsRenumber($(this)); });
      if (mod === 'placements') {
        // Live margin while typing
        var showMargin = function () {
          var g = function (n) { var v = String($form.find('[name=' + n + ']').val() || '').replace(/[,\s₹$]/g, ''); return v === '' || isNaN(+v) ? null : +v; };
          var bill = g('bill_rate'), pay = g('pay_rate'), type = $form.find('[name=rate_type]').val(), cur = $form.find('[name=currency]').val();
          var fee = type === 'One-time fee';
          $form.find('[name=pay_rate]').prop('disabled', fee).closest('label').toggleClass('muted', fee);
          if (bill === null) { $('#plcMargin').html('Margin appears here once the bill rate is entered.'); return; }
          var m = fee ? bill : bill - (pay || 0);
          $('#plcMargin').html('<b>Margin: ' + ATS.money(m, cur) + (bill > 0 && (fee || pay !== null) ? ' (' + (Math.round(m * 1000 / bill) / 10) + '%)' : '') + '</b> ' +
            (fee ? 'per placement (one-time fee)' : 'per ' + { Monthly: 'month', Hourly: 'hour', Daily: 'day', Annual: 'year' }[type]) +
            (!fee && pay === null ? ' · enter the pay rate to see the real margin' : ''));
        };
        $form.off('input.plc change.plc').on('input.plc change.plc', '[name=bill_rate],[name=pay_rate],[name=rate_type],[name=currency]', showMargin);
        showMargin();
      }
      if (mod === 'candidates') {
        // v1.9: read the chosen resume and fill in the fields that are still empty
        $form.off('change.rp').on('change.rp', 'input[type=file][name=resume]', function () {
          var file = this.files && this.files[0];
          if (!file || !/\.(pdf|docx?|DOCX?|PDF)$/.test(file.name)) return;
          var fd = new FormData(); fd.append('action', 'parse'); fd.append('resume', file);
          $('#resumeParseNote').text('Reading the resume…');
          ATS.post('ajax/resume-parse.php', fd).done(function (r) {
            var filled = [], labels = { full_name: 'name', email: 'email', phone: 'phone', alternate_phone: 'secondary number', experience: 'experience',
              skills: 'skills', certification: 'certification', notice_period: 'notice period', current_location: 'location', preferred_locations: 'preferred location', dob: 'date of birth', pan_number: 'PAN', current_company: 'current company' };
            $.each(r.fields || {}, function (k, v) {
              var $i = $form.find('[name=' + k + ']');
              if ($i.length && !String($i.val() || '').trim() && v) { $i.val(v).addClass('autofilled'); filled.push(labels[k] || k); }
            });
            $('#resumeParseNote').text(filled.length ? 'Filled from the resume: ' + filled.join(', ') + '. Please check before saving.' : (r.message || 'Nothing new to fill in from this resume.'));
          }).fail(function (x) { $('#resumeParseNote').text((x.responseJSON || {}).message || 'The resume could not be read. Fill in the details by hand.'); });
        });
        $form.on('input', '.autofilled', function () { $(this).removeClass('autofilled'); });
      }
      if (mod === 'candidates') {
        // v1.9.5: the requirement's client details, read-only (they come from the requirement and are never typed here)
        var cReqs = lk.requirements || [];
        $form.find('[data-field=requirement_id]').after('<div class="wide notice req-client" id="reqClientInfo" style="margin:0"></div>');
        var showClient = function () {
          var r = cReqs.filter(function (x) { return String(x.id) === String($form.find('[name=requirement_id]').val()); })[0];
          if (!r) { $('#reqClientInfo').html('<span class="info">Choose a requirement: its client details appear here automatically.</span>'); return; }
          $('#reqClientInfo').html('<b>Submit To: ' + esc(r.client_name) + '</b>' + (r.end_client_name ? ' · End client: ' + esc(r.end_client_name) : '') +
            (r.payroll_name ? ' · Payroll: ' + esc(r.payroll_name) : '') +
            ((r.location || r.work_mode) ? '<br><span class="info">' + esc([r.location, r.work_mode].filter(Boolean).join(' · ')) + '</span>' : '') +
            '<br><span class="info">From the requirement ' + esc(r.req_code) + '. Change it on the requirement, not here.</span>');
        };
        $form.off('change.rc').on('change.rc', '[name=requirement_id]', showClient);
        showClient();
        if (opts.autoSubmit) {
          // v1.9.14: requirement (and so the client) fixed to the row the button was clicked on; the drop-down is shown
          // read-only and a hidden field carries the value. Saving also creates the client submission.
          var $rq = $form.find('select[name=requirement_id]');
          $rq.prop('disabled', true).removeAttr('name').after('<input type="hidden" name="requirement_id" value="' + esc(opts.requirement.id) + '">');
          $form.find('[data-field=requirement_id]').append('<span class="hint">From the requirement you clicked. To use another one, close this and use its own Add Candidate button.</span>');
          var subStatuses = (ATS.candidateSubStatuses || SUB_STATUSES);
          $('#reqClientInfo').after('<input type="hidden" name="auto_submit" value="1">' +
            '<div class="wide auto-submit-box" data-field="submission_status"><span class="auto-submit-title">Client submission</span>' +
            '<span class="hint">Saving adds this candidate to the Candidate Tracker (and Candidate Database) and creates the client submission for ' + esc(opts.requirement.req_code) +
            ' to ' + esc(opts.requirement.client_name) + '. Duplicates are checked first.</span>' +
            '<span class="auto-submit-row"><label>Submission status <select name="submission_status">' + subStatuses.map(function (s) { return '<option' + (s === 'Submitted' ? ' selected' : '') + '>' + esc(s) + '</option>'; }).join('') + '</select></label>' +
            '<label>Next follow-up <input type="date" name="submission_followup"></label></span></div>');
        }
      }
      if (mod === 'submissions') {
        var reqs = lk.requirements || [];
        var cands = lk.candidates || [];
        var $cSel = $form.find('select[name=candidate_id]'), $rSel = $form.find('select[name=requirement_id]');
        if (row) {
          // v1.9.5: candidate and requirement are fixed once a profile has been submitted
          $cSel.prop('disabled', true).closest('label').append('<span class="hint">Fixed after submission.</span>');
          $rSel.prop('disabled', true).closest('label').append('<span class="hint">Fixed after submission.</span>');
        } else {
          // v1.9.5: only the tracker entries on the chosen requirement can be submitted for it
          var fillCands = function () {
            var reqId = $rSel.val(), keep = $cSel.val();
            var list = reqId ? cands.filter(function (c) { return String(c.requirement_id) === String(reqId); }) : cands;
            $cSel.html(optionList(list, keep, 'id', function (c) { return c.full_name + ' (' + c.cand_code + ')'; },
              reqId && !list.length ? 'No tracker candidates on this requirement yet' : 'Choose a candidate'));
          };
          $form.off('change.pair').on('change.pair', 'select[name=candidate_id]', function () {
            var c = cands.filter(function (x) { return String(x.id) === String($cSel.val()); })[0];
            if (c && c.requirement_id && String(c.requirement_id) !== String($rSel.val())) { $rSel.val(c.requirement_id).trigger('change'); }
          });
          $form.on('change.pair', 'select[name=requirement_id]', fillCands);
          if (!$rSel.val() && $cSel.val()) $cSel.trigger('change'); else fillCands();
        }
        var update = function () {
          var r = reqs.filter(function (x) { return String(x.id) === $form.find('[name=requirement_id]').val(); })[0];
          var $direct = $form.find('[name=submit_direct]');
          if (!r) { $('#routeInfo').html('Choose a requirement to see where this profile will be submitted.'); $direct.prop('checked', false).prop('disabled', true); return; }
          $direct.prop('disabled', !+r.direct_submit_authorized);
          if (!+r.direct_submit_authorized) $direct.prop('checked', false);
          var to = $direct.is(':checked') ? r.end_client_name : r.client_name;
          $('#routeInfo').html('<b>SUBMIT TO: ' + esc(to) + '</b>' + (r.end_client_name ? ' · End client: ' + esc(r.end_client_name) : '') +
            (+r.direct_submit_authorized ? '' : '<br><span class="info">Direct submission to the end client is not authorised for this requirement.</span>'));
        };
        $form.off('change.route').on('change.route', '[name=requirement_id],[name=submit_direct]', update);
        update();
      }
      $form.off('submit').on('submit', function (e) {
        e.preventDefault();
        if (ATS.Rich) ATS.Rich.save(); // v1.9.11: editor HTML -> textareas before FormData
        var rf = this.querySelector('input[type=file][name=resume]');
        var jf = this.querySelector('input[type=file][name=jd_file]');
        if (jf && jf.files && jf.files[0]) {
          var j0 = jf.files[0], jMax = (ATS.config && ATS.config.resumeMaxMb) || 5, jExt = (j0.name.split('.').pop() || '').toLowerCase();
          var jBad = ['pdf', 'doc', 'docx'].indexOf(jExt) === -1 ? 'The client JD must be a PDF, DOC or DOCX file.'
            : (j0.size > jMax * 1048576 ? 'This file is ' + (j0.size / 1048576).toFixed(1) + ' MB. The limit is ' + jMax + ' MB.' : '');
          if (jBad) { ATS.showErrors($form, { jd_file: jBad }, 'Please fix the client JD file.'); return; }
        }
        if (rf && rf.files && rf.files[0]) {
          var f0 = rf.files[0], maxMb = (ATS.config && ATS.config.resumeMaxMb) || 5, ext = (f0.name.split('.').pop() || '').toLowerCase();
          var bad = ['pdf', 'doc', 'docx'].indexOf(ext) === -1 ? 'Resume must be a PDF, DOC or DOCX file.'
            : (f0.size > maxMb * 1048576 ? 'This resume is ' + (f0.size / 1048576).toFixed(1) + ' MB. The limit is ' + maxMb + ' MB.' : '');
          if (bad) { ATS.showErrors($form, { resume: bad }, 'Please fix the resume file.'); return; }
        }
        var cErr = ATS.checkContacts($form);
        if (!$.isEmptyObject(cErr)) { ATS.showErrors($form, cErr, 'Please check the phone numbers and email addresses.'); return; }
        var $btn = $('#formSave');
        if ($btn.prop('disabled')) return; // a save is already running: ignore double clicks / Enter
        var fd = new FormData(this);
        fd.append('module', mod); fd.append('action', 'save'); fd.append('id', row ? row.id : 0);
        var sErr = ATS.appendSamples(fd, $form); // v1.9.58
        if (sErr) { ATS.showErrors($form, { sample_resumes: sErr }, 'Please reduce the sample resumes.'); return; }
        var send = function (useProfile) {
          if (useProfile) {
            fd.set('use_profile', useProfile);
            // v1.9.14: remembered in the form, so a second save (e.g. after giving a reason) does not ask again
            if (!$form.find('input[name=use_profile]').length) $form.find('#formFields').append('<input type="hidden" name="use_profile">'); // rebuilt for every form
            $form.find('input[name=use_profile]').val(useProfile);
          }
          ATS.busy($btn, true);
          ATS.post('ajax/crud.php', fd).done(function (r) {
            dlg.close(); ATS.toast(r.message); ATS.emailToast(r.email); if (onSaved) onSaved(r.row, r);
          }).fail(function (x) {
            var r = x.responseJSON || {};
            if (x.status === 422) ATS.showErrors($form, r.errors, r.message);
            if (x.status === 409 && r.client_duplicate) {
              // v1.9.5: same person, same client recently. Managers give a reason and save again.
              if (!$form.find('[name=override_reason]').length) {
                $form.find('#formFields').append('<label class="wide" data-field="override_reason">Reason for submitting again <span class="req">*</span>' +
                  '<textarea name="override_reason" rows="2" maxlength="400" placeholder="e.g. The client asked for this profile for both roles"></textarea></label>');
              }
              ATS.showErrors($form, { override_reason: r.message }, r.message);
              fd = new FormData($form[0]); fd.append('module', mod); fd.append('action', 'save'); fd.append('id', row ? row.id : 0);
              ATS.appendSamples(fd, $form);
            }
            if (x.status === 409 && r.duplicate) {
              // Same email or phone as an existing Candidate Database profile: reuse it (keeps one record per person)
              ATS.confirm({ title: 'Use the existing profile?', ok: 'Use existing profile', danger: false,
                text: r.message + ' Use the existing profile for ' + r.duplicate.full_name + ' (' + r.duplicate.profile_code + ') and link it to this requirement?' })
                .then(function (ok) { if (ok) send(r.duplicate.id); else ATS.showErrors($form, {}, r.message + ' Change the contact details, or open the Candidate Database.'); });
            }
          }).always(function () { ATS.busy($btn, false); });
        };
        send(null);
      });
      $(dlg).off('close.rich').on('close.rich', function () { if (ATS.Rich) ATS.Rich.detach(dlg); });
      dlg.showModal();
      if (ATS.Rich) ATS.Rich.attach($form);
    });
  };

  // Multi-recruiter picker: search + selected count
  $(document).on('input', '.mp-search', function () {
    var q = this.value.toLowerCase();
    $(this).closest('.multi-pick').find('.mp-item').each(function () { $(this).toggle($(this).text().toLowerCase().indexOf(q) !== -1); });
  });
  $(document).on('change', '.mp-list input', function () {
    var $p = $(this).closest('.multi-pick'); $p.find('.mp-count').text($p.find('.mp-list input:checked').length);
  });

  /* ---------- Job post preview (v1.6.6) ----------
     Candidate-facing only: the direct client / submit-to, end client, payroll company,
     budget / commercial terms, recruiters and internal notes are never included. */
  ATS.formValues = function (form) {
    var o = {};
    $(form).find('input[name],select[name],textarea[name]').each(function () { if (this.type !== 'checkbox' && this.type !== 'file') o[this.name] = $(this).val(); });
    return o;
  };
  function splitSkills(v) {
    return String(v || '').split(/[,;\n|•]+/).map(function (x) { return x.trim(); }).filter(Boolean);
  }
  ATS.jobPost = function (r) {
    var t = function (v) { return String(v == null ? '' : v).trim(); };
    var title = t(r.title) || 'Untitled role';
    var loc = t(r.location), wm = t(r.work_mode);
    var facts = [['Location', loc && wm ? loc + ' (' + wm + ')' : (loc || wm)], ['Experience', t(r.experience)], ['Employment Type', t(r.employment_type)], ['Shift', t(r.shift)],
      ['Industry', t(r.industry)], ['Openings', t(r.openings)], ['Joining', t(r.joining)]].filter(function (f) { return f[1]; });
    var Rich = ATS.Rich;
    var extra = [['Mandatory Certification', ATS.plainCert(r.certification)], ['Interview Process', t(r.interview_process)]].filter(function (f) { return f[1]; });
    var company = (ATS.config && ATS.config.company) || 'Neeha IT Services';
    var closing = 'Interested candidates can share their updated resume with ' + company + '.';
    // v1.9.11: formatted sections (headings, bullets, numbering, tables kept). Old plain-text skills still show as chips.
    var skillSection = function (label, v, light) {
      if (!t(Rich.text(v))) return null;
      if (Rich.isHtml(v)) return { label: label, html: Rich.display(v, 'jp-rich'), text: Rich.text(v) };
      var list = splitSkills(v);
      return { label: label, html: '<div class="jp-chips' + (light ? ' light' : '') + '">' + list.map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + '</div>',
        text: list.map(function (x) { return '• ' + x; }).join('\n') };
    };
    var richSection = function (label, v) {
      return t(Rich.text(v)) ? { label: label, html: Rich.display(v, 'jp-rich jp-jd'), text: Rich.text(v) } : null;
    };
    var top = [skillSection('Mandatory Skills', r.skills), skillSection('Preferred Skills', r.preferred_skills, true)].filter(Boolean);
    var bottom = [richSection('Job Description', r.job_description), richSection('Roles and Responsibilities', r.responsibilities),
      richSection('Candidate Requirements', r.candidate_requirements)].filter(Boolean);
    var sec = function (x) { return '<section><h3>' + esc(x.label) + '</h3>' + x.html + '</section>'; };

    var html = '<article class="jobpost"><p class="jp-kicker">We are hiring</p><h2 class="jp-title">' + esc(title) + '</h2>' +
      (facts.length ? '<dl class="jp-facts">' + facts.map(function (f) { return '<div><dt>' + esc(f[0]) + '</dt><dd>' + esc(f[1]) + '</dd></div>'; }).join('') + '</dl>' : '') +
      top.map(sec).join('') +
      (extra.length ? '<section>' + extra.map(function (f) { return '<p><b>' + esc(f[0]) + ':</b> ' + esc(f[1]) + '</p>'; }).join('') + '</section>' : '') +
      bottom.map(sec).join('') +
      '<p class="jp-closing">' + esc(closing) + '</p></article>';

    var tsec = function (x) { return x.label + ':\n' + x.text + '\n\n'; };
    var text = 'We are hiring: ' + title + '\n\n' +
      (facts.length ? facts.map(function (f) { return f[0] + ': ' + f[1]; }).join('\n') + '\n\n' : '') +
      top.map(tsec).join('') +
      (extra.length ? extra.map(function (f) { return f[0] + ': ' + f[1]; }).join('\n') + '\n\n' : '') +
      bottom.map(tsec).join('') + closing;
    // Formatted copy for email, Word and LinkedIn: inline styles only, so it looks the same wherever it is pasted
    var copyHtml = '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;line-height:1.5;color:#1c2940">' +
      html.replace(/<article class="jobpost">|<\/article>/g, '').replace(/<section>/g, '<div>').replace(/<\/section>/g, '</div>')
        .replace(/<h3>/g, '<h3 style="font-size:16px;margin:16px 0 6px">').replace(/<h2 class="jp-title">/, '<h2 style="font-size:21px;margin:0 0 10px">')
        .replace(/<div class="jp-chips( light)?">([\s\S]*?)<\/div>/g, function (m, l, inner) { return '<p>' + inner.replace(/<span>/g, '').split('</span>').filter(Boolean).join(', ') + '</p>'; })
        .replace(/<table/g, '<table style="border-collapse:collapse"').replace(/<(td|th)(\s|>)/g, '<$1 style="border:1px solid #cfd8e3;padding:4px 8px"$2') + '</div>';
    return { html: html, text: text, copyHtml: copyHtml, empty: !t(r.title) && !bottom.length && !top.length };
  };
  function copyText(text, container) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea'); ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
      (container || document.getElementById('jobPostModal') || document.body).appendChild(ta); ta.select();
      try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); } finally { ta.remove(); }
    });
  }
  ATS.copyText = copyText;
  /** Opens the job post preview for the given values (the open form, or a saved requirement). Nothing is saved. */
  ATS.previewJobPost = function (values) {
    var post = ATS.jobPost(values || {});
    var d = document.getElementById('jobPostModal');
    if (!d) {
      $('body').append('<dialog id="jobPostModal" class="wide-dialog jobpost-dialog" aria-labelledby="jobPostTitle"><h3 id="jobPostTitle">Job Post Preview</h3>' +
        '<p class="info jp-note">Candidate-facing preview of the current values. It is not saved. Client, commercial terms and internal notes are left out.</p>' +
        '<div class="dlg-scroll"><div id="jobPostBody"></div></div><div class="actions"><button type="button" class="secondary" data-close>Close Preview</button>' +
        '<button type="button" class="primary" id="jobPostCopy">Copy Job Post</button></div></dialog>');
      d = document.getElementById('jobPostModal');
    }
    $('#jobPostBody').html(post.empty ? '<p class="muted">Fill in the job title, skills or job description to see the job post.</p>' : post.html);
    $('#jobPostCopy').prop('disabled', post.empty).off('click').on('click', function () {
      (ATS.Rich ? ATS.Rich.copy(post.copyHtml, post.text) : copyText(post.text)).then(function () { ATS.toast('Job post copied. Paste it into LinkedIn, WhatsApp or an email.'); },
        function () { ATS.toast('Could not copy automatically. Select the text in the preview and copy it.', 'warn'); });
    });
    d.showModal();
  };

  /* ---------- details views ---------- */
  /** v1.9.11: a titled block of formatted text, or nothing when empty. */
  function richBlock(label, v, cls) {
    if (!v || !String(v).trim()) return '';
    return '<h4 class="detail-h">' + esc(label) + (cls === 'internal' ? ' <span class="tag grey">internal</span>' : '') + '</h4>' + ATS.Rich.display(v, 'detail-rich');
  }
  function kv(pairs) {
    return '<dl class="kv">' + pairs.filter(function (p) { return p[1] !== null && p[1] !== undefined && p[1] !== ''; }).map(function (p) {
      return '<dt>' + esc(p[0]) + '</dt><dd>' + (p[2] ? p[1] : esc(p[1])) + '</dd>';
    }).join('') + '</dl>';
  }
  function historyList(items, withCode) {
    if (!items || !items.length) return '<p class="muted">No history yet.</p>';
    return '<ul class="timeline">' + items.map(function (h) {
      var same = h.old_status && h.old_status === h.new_status, note = h.note && ['Status changed', 'Submitted'].indexOf(h.note) === -1 ? h.note : '';
      return '<li><b>' + esc(same && note ? note : h.new_status) + '</b>' + (h.old_status && !same ? ' <span class="muted">(from ' + esc(h.old_status) + ')</span>' : '') +
        (note && !same ? ' <span class="muted">· ' + esc(note) + '</span>' : '') +
        (withCode ? ' · ' + esc(h.sub_code) : '') + '<br><span class="info">' + ATS.fmtDate(h.created_at, true) + ' · ' + esc(h.user_name || 'system') + '</span></li>';
    }).join('') + '</ul>';
  }
  ATS.viewRecord = function (cfg, id, table) {
    var mod = cfg.module;
    ATS.get('ajax/crud.php', { module: mod, action: 'get', id: id }).done(function (d) {
      var r = d.row, html = '', title = '', btns = [];
      if (mod === 'requirements') btns.push($('<button class="secondary" type="button">Preview Job Post</button>').on('click', function () { ATS.previewJobPost(r); }));
      if (cfg.can.edit) btns.push($('<button class="primary">Edit</button>').on('click', function () { document.getElementById('detailModal').close(); ATS.openForm(cfg, r, function () { table && table.load(); }); }));
      if (mod === 'requirements') {
        title = r.title;
        html = '<div class="notice"><b>SUBMIT TO: ' + esc(r.client_name) + '</b><br>End client: ' + esc(r.end_client_name || '—') + ' · Payroll: ' + esc(r.payroll_name || '—') +
          '<br>Tell candidates about the end client when asked.' + (+r.direct_submit_authorized ? '<br><b>Direct submission to the end client is authorised for this requirement.</b>' : '') + '</div>' +
          kv([['Requirement ID', r.req_code]].concat(r.client_req_id ? [['Client requirement ID', r.client_req_id]] : []).concat([['Job title', ATS.roleHL(r.title), true], ['Status', r.status],
            ['Created', ATS.fmtDate(r.created_at, true) + (r.created_by_name ? ' by ' + r.created_by_name : '')], ['Client (submit to)', r.client_name], ['End client', r.end_client_name || '—'],
            ['Payroll company', r.payroll_name || '—'], ['Employment type', r.employment_type], ['Industry', r.industry], ['Experience', r.experience], ['Location', r.location],
            ['Work mode', r.work_mode], ['Shift', r.shift], ['Budget / commercial terms', r.budget], ['Joining', r.joining], ['Interview process', r.interview_process],
            ['Mandatory certification', ATS.plainCert(r.certification)], ['Openings', r.openings],
              ['Assigned recruiters', (r.recruiters || []).length ? r.recruiters.map(function (u) { return ATS.recHL(u.name) + (u.email ? ' <span class="info">&lt;' + esc(u.email) + '&gt;</span>' : '') + (u.status === 'inactive' ? ' <span class="tag grey">inactive</span>' : ''); }).join('<br>') : 'Unassigned', true],
            ['Submissions', r.submission_count], ['Last updated', ATS.fmtDate(r.updated_at, true)]])) +
          // v1.9.11: formatted sections (old plain-text values keep their line breaks)
          richBlock('Mandatory Skills', r.skills) + richBlock('Preferred Skills', r.preferred_skills) +
          '<h4 class="detail-h">Job Description / Client JD</h4>' +
          (r.has_jd_file ? '<p class="jd-file">📄 Client JD file: ' + ATS.jdLinks(r) + '</p>' : '') + (r.job_description ? ATS.Rich.display(r.job_description, 'jd-text') : (r.has_jd_file ? '' : '<p class="muted">No job description added yet.</p>')) +
          richBlock('Roles and Responsibilities', r.responsibilities) + richBlock('Candidate Requirements', r.candidate_requirements) +
          richBlock('Additional Client Instructions', r.client_instructions, 'internal') + richBlock('Internal Recruiter Instructions', r.notes, 'internal') +
          // v1.9.58: sample resumes uploaded with the requirement
          (r.sample_resumes && r.sample_resumes.length ? '<h4 class="detail-h">Sample Resumes (' + r.sample_resumes.length + ')</h4><ul class="sample-list">' + r.sample_resumes.map(function (x) {
            return '<li>' + SF_DOC + ' <b>' + esc(x.name) + '</b> <span class="info">' + esc(ATS.fileSize(x.size)) + (x.by ? ' · ' + esc(x.by) : '') + ' · ' + ATS.fmtDate(x.created_at, true) + '</span> · ' + ATS.sampleLinks(x) + '</li>';
          }).join('') + '</ul>' : '') +
          ((d.emails || []).length ? '<h4 style="margin-top:18px;font-size:15px">Recruiter email notifications</h4><ul class="timeline">' + d.emails.map(function (m) {
            var label = { sent: 'Sent', logged: 'Written to mail log (not sent)', failed: 'Failed', skipped: 'Not sent' }[m.status] || m.status;
            return '<li><b>' + esc({ 'new': 'New requirement', updated: 'Requirement updated', reassigned: 'Assigned' }[m.event] || m.event) + '</b> → ' + esc(m.recipient_name || '—') +
              ' · <span class="tag ' + (m.status === 'sent' ? 'success' : m.status === 'failed' ? 'danger' : 'warning') + '">' + esc(label) + '</span><br><span class="info">' + ATS.fmtDate(m.created_at, true) + '</span></li>';
          }).join('') + '</ul>' : '') +
          (d.recruiter_message ? '<h4 style="margin-top:18px;font-size:15px">Recruiter communication</h4><p>“' + esc(d.recruiter_message) + '”</p>' : '');
      } else if (mod === 'candidates') {
        // v1.9.32: Requirement IDs in this view (Requirement row + Submissions table) open Requirements in a new tab, like the tracker list
        title = r.full_name + ' · ' + r.cand_code;
        btns.unshift($('<button class="secondary" type="button">Log contact</button>').on('click', function () { ATS.openContactForm(r, function () { reopen(); }); }));
        // v1.9.5: submit this tracker entry to its requirement's client (candidate and requirement are filled in and fixed)
        var subDone = (d.submissions || []).some(function (s) { return s.req_code === r.requirement_code; });
        if (ATS.submissionConfig && r.requirement_id && !subDone) {
          btns.unshift($('<button class="primary" type="button">Submit to Client</button>').on('click', function () {
            document.getElementById('detailModal').close();
            ATS.openForm(ATS.submissionConfig, null, function () { reopen(); }, { candidate_id: r.id, requirement_id: r.requirement_id, recruiter_id: r.recruiter_id });
          }));
        }
        html = '<div class="contact-bar">' + (ATS.contactButtons({ id: r.id, name: r.full_name, phone: r.phone, email: r.email, role: r.requirement_title }) || '<span class="muted">No phone or email saved.</span>') +
          '<span class="last-contact">Last contacted: <span data-lastc="' + esc(r.id) + '">' + ATS.lastContact(r.last_contacted_at, r.last_contact_channel, r.last_contacted_by_name) + '</span></span></div>' + kv([['Status', ATS.statusTag(r.status), true], ['Requirement', r.requirement_code ? ATS.reqLink(r.requirement_code, ATS.can('requirements', 'view')) + ' — ' + ATS.roleHL(r.requirement_title) : '', true],
          ['Submit To (client)', r.client_name], ['End client', r.end_client_name], ['Payroll company', r.payroll_name], ['Email', r.email], ['Phone', r.phone], ['Secondary number', r.alternate_phone],
          ['Candidate Database', r.profile_id && ATS.can('candidate_database', 'view') ? '<a href="' + esc(ATS.url('modules/candidate-database/index.php?profile=' + r.profile_id)) + '">Open database profile and requirement history</a>' : '', true],
          ['Date', r.sourced_on ? ATS.fmtDate(r.sourced_on) : ''], ['Current company', r.current_company],
          ['Experience', r.experience], ['Relevant experience', r.relevant_experience], ['Certification / verification', r.certification], ['Notice period', r.notice_period], ['Preferred location', r.preferred_locations], ['Current location', r.current_location],
          ['Date of birth', ATS.seesAll ? (r.dob ? ATS.fmtDate(r.dob) : '') : (r.has_dob ? '🔒 saved (HR Director only)' : '')],
          ['PAN card', ATS.seesAll ? (r.pan_number || '') : (r.pan_masked ? r.pan_masked + ' 🔒' : '')],
          ['Current CTC', r.current_ctc], ['Expected CTC', r.expected_ctc], ['Skills', r.skills], ['Assigned recruiter', ATS.recHL(r.recruiter_name), true],
          ['Resume', r.has_resume ? '<a href="' + ATS.url('ajax/resume.php?id=' + r.id) + '">Download ' + esc(r.resume_original || 'resume') + '</a>' : '', true],
          ['Notes', r.notes], ['Added', ATS.fmtDate(r.created_at, true)]]) +
          richBlock('Candidate Profile Summary', r.profile_summary) +
          '<h4 style="margin-top:18px;font-size:15px">Submissions</h4>' +
          ((d.submissions || []).length ? '<div class="tablewrap"><table><thead><tr><th>Submission</th><th>Requirement</th><th>Submitted To</th><th>Status</th><th>Submitted</th></tr></thead><tbody>' +
            d.submissions.map(function (s) { return '<tr><td>' + esc(s.sub_code) + '</td><td>' + ATS.reqLink(s.req_code, ATS.can('requirements', 'view')) + ' — ' + ATS.roleHL(s.title) + '</td><td><span class="pill">' + esc(s.client_name) + '</span></td><td>' + ATS.statusTag(s.status) + '</td><td>' + ATS.fmtDate(s.submitted_at) + '</td></tr>'; }).join('') +
            '</tbody></table></div>' : '<p class="muted">Not submitted to any requirement yet.</p>') +
          '<h4 style="margin-top:18px;font-size:15px">Contact history</h4>' + contactList(d.contacts) +
          '<h4 style="margin-top:18px;font-size:15px">Candidate history</h4>' + historyList(d.history, true);
      } else if (mod === 'submissions') {
        title = r.candidate_name + ' → ' + r.requirement_code;
        var canIv = ATS.can('submissions', 'edit');
        if (canIv) btns.unshift($('<button class="secondary" type="button">Email to Client</button>').on('click', function () { ATS.openClientEmail(r, function () { reopen(); }); }));
        if (canIv) btns.unshift($('<button class="secondary" type="button">Schedule Interview</button>').on('click', function () {
          ATS.openInterviewForm($.extend({}, r, { interview_count: (d.interviews || []).length }), null, function () { reopen(); });
        }));
        if (d.placement === null && ATS.can('placements', 'add') && ['Selected', 'Joined'].indexOf(r.status) !== -1 && ATS.placementConfig) {
          btns.unshift($('<button class="secondary" type="button">Record Placement</button>').on('click', function () { document.getElementById('detailModal').close(); ATS.openPlacementForm(r, function () { reopen(); }); }));
        }
        html = '<div class="notice"><b>SUBMITTED TO: ' + esc(r.client_name) + '</b>' + (r.end_client_name ? ' · End client: ' + esc(r.end_client_name) : '') + '</div>' +
          (d.placement ? '<div class="notice plc-note">★ Placed: started ' + ATS.fmtDate(d.placement.start_date) + ' · ' + esc(d.placement.status) +
            ' · bill ' + ATS.money(d.placement.bill_rate, d.placement.currency) + ' · margin ' + ATS.money(d.placement.margin, d.placement.currency) +
            ' (' + esc(d.placement.rate_type) + ') · <a href="' + esc(ATS.url('modules/placements/index.php?view=' + d.placement.id)) + '">' + esc(d.placement.plc_code) + '</a></div>' : '') +
          kv([['Submission ID', r.sub_code], ['Candidate', r.candidate_name + ' (' + r.candidate_code + ')'], ['Requirement', ATS.reqLink(r.requirement_code, ATS.can('requirements', 'view')) + ' — ' + ATS.roleHL(r.requirement_title), true],
            ['Status', ATS.statusTag(r.status), true], ['Next follow-up', ATS.fmtDate(r.followup_date)], ['Recruiter', ATS.recHL(r.recruiter_name), true],
            ['Client feedback / notes', r.notes], ['Submitted', ATS.fmtDate(r.submitted_at, true)],
            ['Profile emailed to client', r.client_emailed_at ? ATS.fmtDate(r.client_emailed_at, true) : '']]) +
          '<div class="contact-bar">' + ATS.contactButtons({ id: r.candidate_id, name: r.candidate_name, phone: r.candidate_phone, email: r.candidate_email, role: r.requirement_title }) + '</div>' +
          '<h4 style="margin-top:18px;font-size:15px">Interviews</h4>' + interviewList(d.interviews, canIv) +
          '<h4 style="margin-top:18px;font-size:15px">Status history</h4>' + historyList(d.history);
      } else if (mod === 'placements') {
        title = r.candidate_name + ' · ' + r.plc_code;
        var fee = r.rate_type === 'One-time fee';
        html = '<div class="notice"><b>' + esc(r.candidate_name) + '</b> joined <b>' + esc(r.client_name) + '</b>' + (r.end_client_name ? ' (end client ' + esc(r.end_client_name) + ')' : '') +
          ' on ' + ATS.fmtDate(r.start_date) + '</div>' +
          kv([['Placement ID', r.plc_code], ['Status', ATS.statusTag(r.status), true], ['Submission', r.sub_code + ' (' + r.submission_status + ')'],
            ['Requirement', ATS.reqLink(r.requirement_code, ATS.can('requirements', 'view')) + ' — ' + ATS.roleHL(r.requirement_title), true], ['Start date', ATS.fmtDate(r.start_date)], ['End date', r.end_date ? ATS.fmtDate(r.end_date) : ''],
            ['Rate type', r.rate_type + ' · ' + r.currency], [fee ? 'Placement fee' : 'Bill rate', ATS.money(r.bill_rate, r.currency)],
            ['Pay rate', fee ? '' : (r.pay_rate != null ? ATS.money(r.pay_rate, r.currency) : 'not entered')],
            ['Margin', '<b>' + ATS.money(r.margin, r.currency) + '</b>' + (r.margin_pct != null ? ' (' + esc(r.margin_pct) + '%)' : '') + (fee ? '' : ' per ' + ({ Monthly: 'month', Hourly: 'hour', Daily: 'day', Annual: 'year' }[r.rate_type] || '')), true],
            ['Recruiter', ATS.recHL(r.recruiter_name), true], ['Notes', r.notes], ['Recorded', ATS.fmtDate(r.created_at, true) + (r.created_by_name ? ' by ' + r.created_by_name : '')]]);
      } else {
        title = r.name;
        // v1.9.4: every email address and phone number, primary first and marked
        var cList = function (list, href) {
          return (list || []).map(function (v, i) {
            return '<a href="' + esc(href(v)) + '">' + esc(v) + '</a>' + (i === 0 && list.length > 1 ? ' <span class="pill">Primary</span>' : '');
          }).join('<br>');
        };
        var emails = r.emails || (r.email ? [r.email] : []), phones = r.phones || (r.phone ? [r.phone] : []);
        html = kv([['Relationship', r.type], ['Status', r.status], ['Contact person', r.contact_person],
          [emails.length > 1 ? 'Email addresses' : 'Email', cList(emails, function (v) { return 'mailto:' + v; }), true],
          [phones.length > 1 ? 'Phone numbers' : 'Phone', cList(phones, function (v) { return 'tel:' + v.replace(/[^0-9+]/g, ''); }), true], ['Location', r.location],
          ['Requirements', r.requirement_count], ['Notes', r.notes], ['Added', ATS.fmtDate(r.created_at, true)]]);
      }
      ATS.showDetail(title, html, btns);
      // Interview edit buttons inside the details
      $('#detailBody').off('click.iv').on('click.iv', '[data-iv-edit]', function () {
        var iv = (d.interviews || []).filter(function (x) { return +x.id === +$(this).data('iv-edit'); }, this)[0];
        if (iv) ATS.openInterviewForm(r, iv, function () { reopen(); });
      });
    });
    // Refresh the details (and the list behind them) after an interview or contact was saved
    function reopen() {
      var dm = document.getElementById('detailModal');
      if (dm.open) dm.close();
      if (table) table.load();
      ATS.viewRecord(cfg, id, table);
    }
  };

  function contactList(items) {
    if (!items || !items.length) return '<p class="muted">No calls, messages or notes logged yet.</p>';
    var ch = { call: 'Call', whatsapp: 'WhatsApp', email: 'Email', sms: 'SMS', meeting: 'Meeting', other: 'Other' };
    return '<ul class="timeline">' + items.map(function (c) {
      return '<li><b>' + esc(ch[c.channel] || c.channel) + '</b>' + (c.note ? ' · ' + esc(c.note) : '') +
        '<br><span class="info">' + ATS.fmtDate(c.created_at, true) + ' · ' + esc(c.user_name || '—') + '</span></li>';
    }).join('') + '</ul>';
  }
  /** "Log contact" dialog: channel + what was discussed. */
  ATS.openContactForm = function (cand, onSaved) {
    var d = document.getElementById('contactModal');
    if (!d) {
      $('body').append('<dialog id="contactModal" class="narrow" aria-labelledby="ctTitle"><h3 id="ctTitle"></h3><form id="ctForm" novalidate><div class="form-alert hidden"></div>' +
        '<div class="fields"><label class="wide" data-field="channel">How did you contact the candidate?<select name="channel">' +
        [['call', 'Call'], ['whatsapp', 'WhatsApp'], ['email', 'Email'], ['sms', 'SMS'], ['meeting', 'Meeting'], ['other', 'Other']].map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') +
        '</select></label><label class="wide" data-field="note">What happened?<textarea name="note" rows="3" maxlength="500" placeholder="e.g. Interested, will share updated resume by Friday"></textarea></label></div>' +
        '<div class="actions"><button type="button" class="secondary" data-close>Cancel</button><button class="primary" type="submit" id="ctSave">Save</button></div></form></dialog>');
      d = document.getElementById('contactModal');
    }
    $('#ctTitle').text('Log contact · ' + cand.full_name);
    var $f = $('#ctForm'); $f[0].reset(); $f.find('.form-alert').addClass('hidden');
    $f.off('submit').on('submit', function (e) {
      e.preventDefault();
      var $b = $('#ctSave'); if ($b.prop('disabled')) return;
      ATS.busy($b, true);
      ATS.post('ajax/crud.php', { module: 'candidates', action: 'contact', id: cand.id, channel: $f.find('[name=channel]').val(), note: $f.find('[name=note]').val() })
        .done(function (r) { d.close(); ATS.toast(r.message || 'Contact logged.'); if (onSaved) onSaved(r); })
        .fail(function (x) { var r = x.responseJSON || {}; if (x.status === 422) ATS.showErrors($f, r.errors, r.message); })
        .always(function () { ATS.busy($b, false); });
    });
    d.showModal();
  };

  /** v1.9.14: Add Candidate pop-up from a Client Requirements row (requirement and client already chosen). */
  ATS.addCandidateForRequirement = function (r, done) {
    var cfg = ATS.candidateConfig;
    if (!cfg) return;
    var req = { id: r.id, req_code: r.req_code, title: r.title, status: r.status, client_name: r.client_name, end_client_name: r.end_client_name, payroll_name: r.payroll_name,
      location: r.location, work_mode: r.work_mode, direct_submit_authorized: r.direct_submit_authorized };
    // the requirement's (first) assigned recruiter becomes the candidate's recruiter; recruiters always get themselves
    var rec = r.recruiter_id || (r.recruiter_ids || [])[0] || null;
    ATS.openForm(cfg, null, function () { if (done) done(); }, { requirement_id: r.id, recruiter_id: rec },
      { autoSubmit: true, requirement: req, title: 'Add Candidate · ' + r.req_code + ' ' + r.title, saveLabel: 'Save & Submit' });
  };

  /** Wires row buttons, inline selects and delete for a table of a module. */
  ATS.bindRowActions = function (cfg, table, after) {
    var mod = cfg.module;
    var refresh = function () { table.load(); if (after) after(); };
    table.$el.on('click', '[data-act]', function () {
      var id = $(this).closest('tr').data('id');
      var row = (table.data.rows || []).filter(function (r) { return +r.id === +id; })[0];
      var act = $(this).data('act');
      if (act === 'view') ATS.viewRecord(cfg, id, table);
      if (act === 'interview' && row) ATS.openInterviewForm(row, null, refresh);
      if (act === 'send' && row) ATS.openClientEmail(row, refresh);
      if (act === 'share' && row) ATS.openStatusLinks(row);
      if (act === 'addcand' && row) ATS.addCandidateForRequirement(row, refresh);
      if (act === 'edit') ATS.get('ajax/crud.php', { module: mod, action: 'get', id: id }).done(function (d) { ATS.openForm(cfg, d.row, refresh); });
      if (act === 'delete') {
        var label = row ? (row.req_code || row.cand_code || row.sub_code || row.name) + ' ' + (row.title || row.full_name || row.candidate_name || '') : '#' + id;
        ATS.confirm({ title: 'Delete ' + cfg.singular + '?', text: 'Delete ' + label.trim() + '? It will be removed from all lists. This is recorded in the activity log.' }).then(function (ok) {
          if (ok) ATS.post('ajax/crud.php', { module: mod, action: 'delete', id: id }).done(function (r) { ATS.toast(r.message); refresh(); });
        });
      }
    });
    // v1.9.12: inline requirement status. The drop-down is locked while saving and goes back to the old value on an error.
    table.$el.on('change', 'select[data-rstatus]', function () {
      var $s = $(this), prev = String($s.data('prev') || ''), val = $s.val(), id = $s.data('rstatus');
      if (val === prev) return;
      $s.prop('disabled', true).addClass('saving');
      ATS.post('ajax/crud.php', { module: 'requirements', action: 'status', id: id, status: val })
        .done(function (r) {
          var st = (r.row && r.row.status) || val;
          $s.data('prev', st).attr('data-prev', st).val(st);
          $s.removeClass('success warning danger grey').addClass(ATS.statusColor(st));
          var row = (table.data.rows || []).filter(function (x) { return +x.id === +id; })[0];
          if (row && r.row) $.extend(row, r.row);
          ATS.toast(r.message || 'Status updated.');
          if (r.changed) table.load(); // v1.9.30: reload so the Updated date shows and the latest-first order moves the row up
          if (after) after();
        })
        .fail(function (x) {
          $s.val(prev); // other errors (no access, network) are already shown by ATS.post
          if (x && x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Could not update the status.', 'error');
        })
        .always(function () { $s.prop('disabled', false).removeClass('saving'); });
    });
    // v1.9.16: inline candidate status (same behaviour as the requirement drop-down above)
    table.$el.on('change', 'select[data-cstatus]', function () {
      var $s = $(this), prev = String($s.data('prev') || ''), val = $s.val(), id = $s.data('cstatus');
      if (val === prev) return;
      $s.prop('disabled', true).addClass('saving');
      ATS.post('ajax/crud.php', { module: 'candidates', action: 'status', id: id, status: val })
        .done(function (r) {
          var st = (r.row && r.row.status) || val;
          $s.data('prev', st).attr('data-prev', st).val(st);
          $s.removeClass('success warning danger grey').addClass(ATS.statusColor(st));
          var row = (table.data.rows || []).filter(function (x) { return +x.id === +id; })[0];
          if (row && r.row) $.extend(row, r.row);
          ATS.toast(r.message || 'Status updated.');
          if (after) after();
        })
        .fail(function (x) {
          $s.val(prev); // other errors (no access, network) are already shown by ATS.post
          if (x && x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Could not update the status.', 'error');
        })
        .always(function () { $s.prop('disabled', false).removeClass('saving'); });
    });
    table.$el.on('change', 'select[data-status]', function () {
      // v1.9.14: locked while saving, coloured like the status tag, back to the old value on an error
      var $s = $(this), prev = String($s.data('prev') || ''), val = $s.val();
      $s.prop('disabled', true).addClass('saving');
      ATS.post('ajax/crud.php', { module: 'submissions', action: 'status', id: $s.data('status'), status: val })
        .done(function (r) {
          $s.data('prev', val).attr('data-prev', val).removeClass('success warning danger grey').addClass(ATS.statusColor(val));
          ATS.toast(r.message); if (after) after(); if (val === 'Joined' && r.row) ATS.offerPlacement(r.row, refresh);
        })
        .fail(function (x) { $s.val(prev); if (x && x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Could not update the status.', 'error'); })
        .always(function () { $s.prop('disabled', false).removeClass('saving'); });
    });
  };

  /** Builds a full module page: toolbar (search, filters, add, export, import) + table. */
  ATS.modulePage = function (cfg) {
    var mod = cfg.module, t = titles[mod];
    var qs = new URLSearchParams(location.search);
    var $tb = $('#toolbar');
    var h = '<input type="search" class="search" id="search" placeholder="' + esc(t.search) + '" aria-label="Search">';
    // v1.9.9: Requirements and Candidate Tracker use DataTables; their drop-downs move under the column headers
    var useDT = ATS.DTGrid && ATS.DTGrid.supports(mod), owned = useDT ? ATS.DTGrid.ownedParams(cfg) : [];
    cfg.filters.forEach(function (f) {
      if (owned.indexOf(f.name) !== -1) return;
      h += '<select class="filters" data-filter="' + esc(f.name) + '" aria-label="' + esc(f.label) + '"><option value="">' + esc(f.label) + '</option>' +
        f.options.map(function (o) { return '<option value="' + esc(o.value) + '"' + (qs.get(f.name) === o.value ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('') + '</select>';
    });
    if (mod === 'requirements') {
      // Sort control for the card layout on phones/tablets, where the sortable column headers are hidden
      h += '<select id="cardSort" class="card-sort" aria-label="Sort requirements">' +
        [['created|desc', 'Sort: Newest first'], ['created|asc', 'Sort: Oldest first'], ['code|asc', 'Sort: Requirement ID'], ['title|asc', 'Sort: Job title'], ['status|asc', 'Sort: Status']]
          .map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') + '</select>';
    }
    // v1.9.20: every module list has Clear filters (search box, drop-downs and column filters)
    h += '<button class="secondary" id="clearFilters" type="button" title="Clear the search box and every filter">Clear filters</button>';
    if (cfg.can.add) h += '<button class="primary" id="addBtn">' + esc(t.addBtn) + '</button>';
    if (mod === 'submissions') h += '<a class="secondary btnlink" href="' + esc(ATS.url('modules/submissions/board.php' + (qs.get('requirement_id') ? '?requirement=' + encodeURIComponent(qs.get('requirement_id')) : ''))) + '">Pipeline board</a>';
    if (cfg.can['export']) h += '<button class="secondary" id="exportBtn">Export CSV</button>';
    if (cfg.can['import'] && cfg.importable) h += '<button class="secondary" id="importBtn">Import CSV</button>';
    $tb.html(h);

    var params = {};
    cfg.filters.forEach(function (f) { if (qs.get(f.name)) params[f.name] = qs.get(f.name); });
    if (qs.get('q')) { params.q = qs.get('q'); $('#search').val(params.q); }
    // v1.9.31: link from the Candidate Tracker (?requirement=NEEHA-REQ-0056): the search box shows the ID and the
    // list shows only the requirement with exactly that ID. Typing in the search box or Clear filters lifts it.
    var reqParam = mod === 'requirements' ? (qs.get('requirement') || '').trim() : '';
    if (reqParam && ATS.REQ_ID_RE.test(reqParam)) { params.requirement = reqParam; params.q = reqParam; $('#search').val(reqParam); }
    function dropReqParam() {
      if (!table.state.requirement) return;
      table.state.requirement = '';
      if (window.history && history.replaceState) {
        var u = new URLSearchParams(location.search); u.delete('requirement');
        history.replaceState(null, '', location.pathname + (u.toString() ? '?' + u.toString() : ''));
      }
    }
    // v1.7 bulk actions: tick-box column + action bar (only for users who may change or export these records)
    var bulkOn = (cfg.bulk || []).length > 0 || (cfg.can['export'] && mod !== 'clients');
    var columns = ATS.columnsFor(mod, cfg);
    if (bulkOn) {
      columns.unshift({ cls: 'sel-cell', head: '<input type="checkbox" class="sel-all" aria-label="Select all rows on this page">',
        render: function (r) { return '<input type="checkbox" class="sel-row" value="' + esc(r.id) + '" aria-label="Select row"' + (table.selected[r.id] ? ' checked' : '') + '>'; } });
    }
    var table = new (useDT ? ATS.DTGrid : ATS.DataTable)({ el: '#listTable', url: 'ajax/crud.php', cfg: cfg, params: $.extend({ module: mod, action: 'list' }, params),
      cards: mod === 'requirements', onLoad: function () { $('#cardSort').val(table.state.sort + '|' + table.state.dir); if (bulkOn) bulkSync(); },
      columns: columns, base: ['module', 'action'], onClear: clearAll,
      empty: { requirements: 'No requirements assigned to this view.', candidates: 'No candidates recorded yet.', submissions: 'No submissions recorded yet.', clients: 'No clients yet.', placements: 'No placements recorded yet.' }[mod],
      // v1.9.20 (audit ATS-01/02): a search or filter with no result must not read as "nothing recorded"
      zero: { requirements: 'No requirements match the current search or filters.', candidates: 'No candidates match the current search or filters.', submissions: 'No submissions match the current search or filters.',
        clients: 'No clients match the current search or filters.', placements: 'No placements match the current search or filters.' }[mod] });
    /** Clears the toolbar search, drop-downs, column filters and filter values from the address bar. */
    function clearAll() {
      clearTimeout(timer);
      dropReqParam(); // v1.9.31
      $('#search').val(''); $tb.find('[data-filter]').val('');
      var p = { q: '' };
      cfg.filters.forEach(function (f) { p[f.name] = ''; });
      if (window.history && history.replaceState) {
        var u = new URLSearchParams(location.search); u.delete('q'); cfg.filters.forEach(function (f) { u.delete(f.name); });
        history.replaceState(null, '', location.pathname + (u.toString() ? '?' + u.toString() : ''));
      }
      $.extend(table.state, p);
      return table.clearFilters();
    }
    table.selected = {};
    // A new search or filter starts a new selection (page changes and sorting keep it)
    var baseSet = table.set;
    table.set = function (p) { table.selected = {}; return baseSet.call(table, p); };
    if (bulkOn) {
      var statusOpts = (cfg.fields.filter(function (f) { return f.name === 'status'; })[0] || {}).options || [];
      var ops = cfg.bulk || [];
      var bar = '<span class="bulk-count"><b id="bulkN">0</b> selected</span>';
      if (ops.indexOf('status') !== -1) bar += '<span class="bulk-op"><select id="bulkStatus" aria-label="New status"><option value="">Change status…</option>' + statusOpts.map(function (o) { return '<option>' + esc(o) + '</option>'; }).join('') + '</select><button class="secondary" data-bulk="status">Apply</button></span>';
      if (ops.indexOf('followup') !== -1) bar += '<span class="bulk-op"><input type="date" id="bulkFollowup" aria-label="Next follow-up date"><button class="secondary" data-bulk="followup">Set follow-up</button></span>';
      if (ops.indexOf('recruiter') !== -1) bar += '<span class="bulk-op"><select id="bulkRecruiter" aria-label="Assign to"><option value="">Assign to…</option><option value="none">Unassigned</option>' +
        (cfg.assignees || []).map(function (u) { return '<option value="' + esc(u.id) + '">' + esc(u.name) + '</option>'; }).join('') + '</select><button class="secondary" data-bulk="recruiter">Assign</button></span>';
      if (cfg.can['export']) bar += '<button class="secondary" data-bulk="export">Export selected</button>';
      bar += '<button class="linkbtn" data-bulk="clear">Clear selection</button>';
      $('<div class="bulk-bar" id="bulkBar" hidden role="region" aria-label="Bulk actions">' + bar + '</div>').insertBefore('#listTable');
    }
    function selectedIds() { return Object.keys(table.selected); }
    function bulkSync() {
      var n = selectedIds().length, $rows = table.$el.find('.sel-row');
      $('#bulkN').text(n); $('#bulkBar').prop('hidden', n === 0);
      table.$el.find('.sel-all').prop('checked', $rows.length > 0 && $rows.filter(':checked').length === $rows.length);
    }
    table.$el.on('change', '.sel-row', function () {
      if (this.checked) table.selected[this.value] = true; else delete table.selected[this.value];
      $(this).closest('tr').toggleClass('selected', this.checked); bulkSync();
    });
    table.$el.on('change', '.sel-all', function () {
      var on = this.checked;
      table.$el.find('.sel-row').each(function () { this.checked = on; if (on) table.selected[this.value] = true; else delete table.selected[this.value]; $(this).closest('tr').toggleClass('selected', on); });
      bulkSync();
    });
    $('#listPanel').on('click', '[data-bulk]', function () {
      var op = $(this).data('bulk'), ids = selectedIds(), $b = $(this);
      if (op === 'clear') { table.selected = {}; table.$el.find('.sel-row').prop('checked', false).closest('tr').removeClass('selected'); bulkSync(); return; }
      if (!ids.length) return;
      if (op === 'export') { var p = $.extend({}, table.state, { action: 'export', ids: ids.join(',') }); delete p.page; delete p.per_page; window.location = ATS.url('ajax/crud.php?' + $.param(p)); return; }
      var value = op === 'status' ? $('#bulkStatus').val() : op === 'followup' ? $('#bulkFollowup').val() : $('#bulkRecruiter').val();
      if (op !== 'followup' && !value) { ATS.toast(op === 'status' ? 'Choose the new status first.' : 'Choose who to assign first.', 'warn'); return; }
      var what = op === 'status' ? 'set the status to "' + value + '"' : op === 'followup' ? (value ? 'set the next follow-up to ' + ATS.fmtDate(value) : 'clear the follow-up date') :
        'assign them to ' + $('#bulkRecruiter option:selected').text();
      ATS.confirm({ title: 'Change ' + ids.length + ' ' + (ids.length === 1 ? cfg.singular : mod) + '?', text: 'This will ' + what + ' for the ' + ids.length + ' selected row(s). Each change is recorded in the activity log.', ok: 'Apply', danger: false })
        .then(function (ok) {
          if (!ok) return;
          ATS.busy($b, true);
          ATS.post('ajax/crud.php', { module: mod, action: 'bulk', op: op, value: value, ids: ids.join(',') })
            .done(function (r) { ATS.toast(r.message); table.selected = {}; table.load(); })
            .fail(function (x) { if (x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Could not apply the change.', 'error'); })
            .always(function () { ATS.busy($b, false); });
        });
    });
    var start = function () { table.load(); };
    if (cfg.canAssign) ATS.get('ajax/crud.php', { module: mod, action: 'lookups' }).done(function (lk) { ATS._users = lk.users; start(); }); else start();
    ATS.bindRowActions(cfg, table);
    // Direct link from the recruiter email: modules/requirements/index.php?view=ID
    if (/^\d+$/.test(qs.get('view') || '')) ATS.viewRecord(cfg, +qs.get('view'), table);

    var timer;
    $('#search').on('input', function () { var v = this.value; clearTimeout(timer); timer = setTimeout(function () { dropReqParam(); table.set({ q: v }); }, 250); });
    $('#clearFilters').on('click', clearAll);
    $tb.on('change', '#cardSort', function () { var v = this.value.split('|'); table.set({ sort: v[0], dir: v[1] }); });
    $tb.on('change', '[data-filter]', function () { var p = {}; p[$(this).data('filter')] = this.value; table.set(p); });
    $('#addBtn').on('click', function () { ATS.openForm(cfg, null, function () { table.load(); }); });
    $('#exportBtn').on('click', function () {
      var p = $.extend({}, table.state, { action: 'export' }); delete p.page; delete p.per_page;
      window.location = ATS.url('ajax/crud.php?' + $.param(p));
    });
    $('#importBtn').on('click', function () {
      ATS.showDetail('Import ' + mod + ' from CSV',
        '<p>Upload a CSV file whose first row holds column names. Use the same headers as Export CSV or the template. Each row is validated like the form; rows with problems are skipped and listed.</p>' +
        '<p><a href="' + ATS.url('ajax/crud.php?module=' + mod + '&action=template') + '">Download the import template</a></p>' +
        '<form id="importForm"><input type="file" name="file" accept=".csv,text/csv" required> <button class="primary" type="submit">Import</button></form><div id="importResult" style="margin-top:14px"></div>');
      $('#importForm').on('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(this); fd.append('module', mod); fd.append('action', 'import');
        var $b = $(this).find('button'); ATS.busy($b, true);
        ATS.post('ajax/crud.php', fd).done(function (r) {
          ATS.toast(r.message); table.load();
          $('#importResult').html('<div class="msg-ok">' + esc(r.message) + '</div>' + (r.failed.length ? '<ul class="timeline">' + r.failed.map(function (f) { return '<li>Row ' + f[0] + ': ' + esc(f[1]) + '</li>'; }).join('') + '</ul>' : ''));
        }).fail(function (x) { if (x.status === 422) $('#importResult').html('<div class="msg-err">' + esc((x.responseJSON || {}).message) + '</div>'); })
          .always(function () { ATS.busy($b, false); });
      });
    });
    return table;
  };

  /* ---------- v1.9: placements from a submission ---------- */
  ATS.openPlacementForm = function (sub, onSaved) {
    if (!ATS.placementConfig) return;
    ATS.openForm(ATS.placementConfig, null, onSaved, { submission_id: sub.id, start_date: new Date().toISOString().slice(0, 10) });
  };
  /** After a submission moves to Joined: offer to record the placement (only when none exists yet). */
  ATS.offerPlacement = function (sub, onSaved) {
    if (!ATS.placementConfig || !ATS.can('placements', 'add')) return;
    ATS.get('ajax/crud.php', { module: 'submissions', action: 'get', id: sub.id }).done(function (d) {
      if (d.placement !== null) return;
      ATS.confirm({ title: 'Record the placement?', ok: 'Record placement', danger: false,
        text: (sub.candidate_name || 'The candidate') + ' has joined. Record the start date, bill rate and pay rate now? You can also do it later from Placements.' })
        .then(function (ok) { if (ok) ATS.openPlacementForm(sub, onSaved); });
    });
  };

  /* ---------- v1.9: read-only client status links ---------- */
  ATS.openStatusLinks = function (client) {
    var d = document.getElementById('linkModal');
    if (!d) {
      $('body').append('<dialog id="linkModal" class="wide-dialog" aria-labelledby="linkTitle"><h3 id="linkTitle"></h3><div class="dlg-scroll"><div id="linkBody"></div></div>' +
        '<div class="actions"><button type="button" class="secondary" data-close>Close</button></div></dialog>');
      d = document.getElementById('linkModal');
      $(d).on('click', '[data-close]', function () { d.close(); });
    }
    function load() {
      ATS.get('ajax/client-links.php', { action: 'list', client_id: client.id }).done(function (r) {
        $('#linkTitle').text('Status link · ' + r.client.name);
        var h = '<p class="muted">A read-only page the client opens without logging in. It lists the profiles submitted to ' + esc(r.client.name) +
          ' with their status, experience, notice period, location and next interview. Candidate phone numbers, email addresses, CTC, recruiter details and internal notes are never shown.</p>';
        if (r.refusal) {
          h += '<div class="notice">' + esc(r.refusal) + '</div>';
        } else {
          h += '<form id="linkForm" class="fields link-form"><label>Requirement<select name="requirement_id"><option value="">All requirements of this client</option>' +
            r.requirements.map(function (q) { return '<option value="' + esc(q.id) + '">' + esc(q.req_code + ' — ' + q.title) + (q.status !== 'Active' ? ' (' + esc(q.status) + ')' : '') + '</option>'; }).join('') + '</select></label>' +
            '<label>Valid for<select name="days">' + r.days.map(function (n) { return '<option value="' + n + '"' + (n === 90 ? ' selected' : '') + '>' + (n ? n + ' days' : 'No expiry') + '</option>'; }).join('') + '</select></label>' +
            '<label>Candidate names<select name="show_names"><option value="full">Full name</option><option value="initials">Initials only (e.g. P. S.)</option></select></label>' +
            '<label>Label (for you)<input name="label" maxlength="150" placeholder="e.g. Sent to Ravi, Nov 2026"></label>' +
            '<label class="check wide"><input type="checkbox" name="hide_rejected" value="1"> <span>Leave out rejected profiles</span></label>' +
            '<div class="wide"><button class="primary" type="submit">Create link</button></div></form>';
        }
        h += '<h4 class="detail-h">Links</h4>';
        h += r.links.length ? '<div class="tablewrap"><table class="link-table"><thead><tr><th>Link</th><th>Shows</th><th>Valid until</th><th>Opened</th><th></th></tr></thead><tbody>' +
          r.links.map(function (l) {
            var st = { active: '<span class="tag success">Active</span>', expired: '<span class="tag grey">Expired</span>', revoked: '<span class="tag danger">Turned off</span>' }[l.state];
            return '<tr><td>' + st + ' ' + esc(l.label || '') + '<br><span class="info">Created ' + ATS.fmtDate(l.created_at) + ' by ' + esc(l.created_by_name || '—') + '</span>' +
              (l.state === 'active' ? '<input class="link-url" readonly value="' + esc(l.url) + '" aria-label="Link">' : '') + '</td>' +
              '<td>' + (l.req_code ? esc(l.req_code) : 'All requirements') + '<br><span class="info">' + (l.show_names === 'initials' ? 'Initials' : 'Full names') + (+l.hide_rejected ? ', no rejected' : '') + '</span></td>' +
              '<td>' + (l.expires_at ? ATS.fmtDate(l.expires_at) : 'No expiry') + '</td>' +
              '<td>' + esc(l.view_count) + '×' + (l.last_viewed_at ? '<br><span class="info">last ' + ATS.fmtDate(l.last_viewed_at, true) + '</span>' : '') + '</td>' +
              '<td class="nowrap">' + (l.state === 'active' ? '<span class="row-links"><button type="button" class="icon-btn" data-copy="' + esc(l.url) + '" title="Copy link" aria-label="Copy link">' + iconSvg('copy') + '</button>' + iconLink('open', 'Open link in a new tab', l.url, 'icon-btn', ' target="_blank" rel="noopener"') + '<button type="button" class="icon-btn danger" data-revoke="' + esc(l.id) + '" title="Turn off this link" aria-label="Turn off this link">' + iconSvg('off') + '</button></span>' : '') + '</td></tr>';
          }).join('') + '</tbody></table></div>' : '<p class="muted">No links yet.</p>';
        $('#linkBody').html(h);
      });
    }
    $(d).off('submit.l click.l')
      .on('submit.l', '#linkForm', function (e) {
        e.preventDefault();
        var $b = $(this).find('button[type=submit]'); ATS.busy($b, true);
        var data = { action: 'create', client_id: client.id };
        $(this).serializeArray().forEach(function (f) { data[f.name] = f.value; });
        ATS.post('ajax/client-links.php', data).done(function (r) {
          ATS.copyText(r.url, d).then(function () { ATS.toast('Link created and copied. Paste it in your email to the client.'); }, function () { ATS.toast(r.message); });
          load();
        }).fail(function (x) { ATS.toast((x.responseJSON || {}).message || 'Could not create the link.', 'error'); }).always(function () { ATS.busy($b, false); });
      })
      .on('click.l', '[data-copy]', function () { ATS.copyText($(this).data('copy'), d).then(function () { ATS.toast('Link copied.'); }); })
      .on('click.l', '[data-revoke]', function () {
        var id = $(this).data('revoke');
        ATS.confirm({ title: 'Turn off this link?', text: 'The client will no longer be able to open it. You can create a new link at any time.', ok: 'Turn off' })
          .then(function (ok) { if (ok) ATS.post('ajax/client-links.php', { action: 'revoke', id: id }).done(function (r) { ATS.toast(r.message); load(); }); });
      });
    $('#linkBody').html('<p class="muted">Loading…</p>');
    d.showModal();
    load();
  };

  /* ---------- v1.9: Placements page summary ---------- */
  function placementSummary(s) {
    if (!s) return;
    var cards = '<div class="card"><span class="muted">Active placements</span><strong>' + esc(s.active) + '</strong><span class="info">running today</span></div>' +
      '<div class="card"><span class="muted">Started this year</span><strong>' + esc(s.started) + '</strong></div>';
    (s.currencies || []).forEach(function (c) {
      if (!c.active && !c.fees) return;
      cards += '<div class="card"><span class="muted">Monthly billing' + (s.currencies.length > 1 ? ' · ' + esc(c.currency) : '') + '</span><strong>' + ATS.money(c.monthly_billing, c.currency) + '</strong><span class="info">' + esc(c.active) + ' active</span></div>' +
        '<div class="card"><span class="muted">Monthly margin' + (s.currencies.length > 1 ? ' · ' + esc(c.currency) : '') + '</span><strong>' + ATS.money(c.monthly_margin, c.currency) + '</strong><span class="info">' + (c.margin_pct != null ? esc(c.margin_pct) + '% of billing' : '') + '</span></div>' +
        (c.fees ? '<div class="card"><span class="muted">One-time fees this year' + (s.currencies.length > 1 ? ' · ' + esc(c.currency) : '') + '</span><strong>' + ATS.money(c.fees, c.currency) + '</strong></div>' : '');
    });
    $('#plcCards').html(cards);
    if ((s.clients || []).length) {
      $('#plcClients').prop('hidden', false);
      $('#plcClientTable').html('<div class="tablewrap"><table><thead><tr><th>Client</th><th>Active</th><th>Monthly billing</th><th>Monthly margin</th><th>Margin %</th></tr></thead><tbody>' +
        s.clients.map(function (c) { return '<tr><td><b>' + esc(c.client) + '</b></td><td>' + esc(c.active) + '</td><td>' + ATS.money(c.monthly_billing, c.currency) + '</td><td>' + ATS.money(c.monthly_margin, c.currency) + '</td><td>' + (c.margin_pct != null ? esc(c.margin_pct) + '%' : '—') + '</td></tr>'; }).join('') +
        '</tbody></table></div><p class="info">Hourly rates × ' + esc(s.hours_per_month) + ' hours and daily rates × ' + esc(s.days_per_month) + ' days per month (Settings), annual rates ÷ 12. One-time fees are not monthly.</p>');
    }
  }

  // Auto-start on the four module pages
  $(function () {
    if (ATS.config && ATS.config.module && $('#listTable').length && titles[ATS.config.module]) ATS.modulePage(ATS.config);
    if (ATS.config && ATS.config.module === 'placements') placementSummary(ATS.config.summary);
  });
})(jQuery);

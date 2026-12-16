/* Candidate Database page (v1.6): search, profile view, add / edit, Add to Requirement, Excel import. */
(function ($) {
  'use strict';
  var cfg = ATS.config || {}, esc = ATS.esc;
  var state = { action: 'list', skills: '', match: 'all', location: '', min_exp: '', requirement: '', sort: 'created', dir: 'desc' };
  var reqLabel = function (id) { var r = (cfg.requirements || []).filter(function (x) { return String(x.id) === String(id); })[0]; return r ? r.label : ''; };

  /* ---------- toolbar ---------- */
  var b = '';
  // v1.9.20 (audit): Add / Import stay disabled with a loading state until the page has finished starting
  var WAIT = ' disabled aria-disabled="true" aria-busy="true" title="Loading the candidate database…"';
  if (cfg.canAdd) b += '<button class="primary is-loading" id="cdbAdd" type="button"' + WAIT + '>+ Add Candidate</button>';
  if (cfg.canImport) b += '<button class="primary is-loading" id="cdbImport" type="button"' + WAIT + '>Import Excel</button>';
  $('#cdbButtons').html(b);
  $('#cdbTarget').append((cfg.requirements || []).map(function (r) {
    return '<option value="' + r.id + '">' + esc(r.label) + (r.status !== 'Active' ? ' (' + esc(r.status) + ')' : '') + '</option>';
  }).join(''));

  function syncInputs() {
    $('#cdbSkills').val(state.skills); $('#cdbLocation').val(state.location); $('#cdbExp').val(state.min_exp);
    $('#cdbTarget').val(state.requirement); $('#cdbSort').val(sortName(state.sort, state.dir)); $('#cdbMatch').val(state.match);
  }

  /* ---------- results: v1.9.17 DataTable (ATS.DTGrid, server-side paging / sorting / column search) ---------- */
  var grid = null, wantMatch = false;
  var MATCH_COL = 5;
  function filtersUsed() {
    return !!(String(state.skills || '').trim() || String(state.location || '').trim() || String(state.min_exp || '').trim() || (grid && grid.hasFilters()));
  }
  var columns = [
    { title: 'Candidate', sort: 'name', render: function (p) {
      return '<button class="link" data-profile="' + p.id + '">' + esc(p.full_name) + '</button><br><span class="info">' + esc(p.profile_code) +
        (+p.link_count ? ' · ' + p.link_count + ' requirement' + (+p.link_count === 1 ? '' : 's') : '') + '</span>';
    } },
    { title: 'Designation / skills', sort: 'designation', cls: 'cdb-skills-cell', render: function (p) {
      return (ATS.roleHL ? ATS.roleHL(p.designation) : esc(p.designation || '')) + (p.company ? ' <span class="info">· ' + esc(p.company) + '</span>' : '') + '<br><span class="info">' + esc(p.skills || '') + '</span>';
    } },
    { title: 'Location', sort: 'location', render: function (p) {
      return esc(p.current_location || '—') + (p.preferred_locations ? '<br><span class="info">Prefers ' + esc(p.preferred_locations) + '</span>' : '');
    } },
    { title: 'Experience', sort: 'experience', render: function (p) { return esc(p.experience || '—'); } },
    { title: 'Added', sort: 'created', cls: 'date-cell', render: function (p) { return ATS.dmyCell(p.created_at); } },
    { title: 'Match', sort: 'match', cls: 'match-cell', head: '<span title="Mandatory skills 60, preferred skills 15, experience 15, location 10">Match</span>',
      render: function (p) { return matchCell(p.match); } }
    // v1.9.18: no "Add to Requirement" column in the list (user request); it stays in the profile dialog
  ];
  /* The Sort drop-down and the column headers set the same order */
  var SORTS = { match: ['match', 'desc'], recent: ['created', 'desc'], name: ['name', 'asc'], experience: ['experience', 'desc'] };
  function sortName(sort, dir) {
    var k; for (k in SORTS) if (SORTS[k][0] === sort && SORTS[k][1] === dir) return k;
    return '';
  }
  function showMatch(on) { if (grid && grid.dt) grid.dt.column(MATCH_COL).visible(!!on); }
  var ready = false;
  function markReady() {
    if (ready) return;
    ready = true;
    $('#cdbAdd,#cdbImport').prop('disabled', false).removeAttr('aria-disabled aria-busy title').removeClass('is-loading');
  }
  function onLoad(d) {
    markReady();
    var target = state.requirement;
    showMatch(d.has_match);
    $('#cdbSort').val(sortName(d.sort, d.dir));
    $('#cdbInfo').html('<p class="cdb-count"><b>' + (+d.total).toLocaleString('en-IN') + '</b> matching candidate' + (+d.total === 1 ? '' : 's') +
      (target ? ' · Linking to <b>' + esc(reqLabel(target)) + '</b>' : '') + '</p>' +
      (d.rank_limited ? '<p class="info">Best match ranks the newest ' + (3000).toLocaleString('en-IN') + ' of these results. Add a keyword or location to narrow the search.</p>' : '') +
      (wantMatch && !d.has_match ? '<p class="info">Choose a requirement under “Link candidates to requirement” to sort by best match.</p>' : ''));
  }
  function startGrid() {
    var gcfg = $.extend({}, cfg, { module: 'candidate_database', filters: [], defaultSort: { key: 'created', dir: 'desc' } });
    columns[MATCH_COL].visible = !!state.requirement;
    grid = new ATS.DTGrid({
      el: '#cdbGrid', url: 'ajax/candidate-db.php', cfg: gcfg, columns: columns, params: state, onLoad: onLoad,
      empty: '<div class="cdb-empty"><b>No candidate profiles yet.</b></div>',
      zero: '<div class="cdb-empty"><b>No matching candidates found.</b><br>Try fewer or different keywords, choose “Match any keyword”, or remove the location / experience / column filters.<br><button class="secondary" type="button" data-reset>Clear search / Reset filters</button></div>'
    });
    state = grid.state; // one state object: the grid sends it with every request
    return grid.load();
  }
  function load() { return grid ? grid.load() : $.Deferred().resolve().promise(); }
  function search(params) { $.extend(state, params || {}); return grid.set({}); }

  /* v1.8 match score: "82% match" with the matched and missing mandatory skills */
  function matchCell(m) {
    if (!m || m.score == null) return '<span class="muted">—</span>';
    var cls = m.score >= 75 ? 'high' : m.score >= 50 ? 'mid' : 'low';
    var parts = m.parts || {}, tip = [];
    if (parts.mandatory) tip.push('Mandatory skills ' + parts.mandatory);
    if (parts.preferred) tip.push('Preferred skills ' + parts.preferred);
    if (parts.experience) tip.push('Experience ' + parts.experience);
    if (parts.location) tip.push('Location ' + parts.location);
    return '<span class="match-badge ' + cls + '" title="' + esc(tip.join(' · ')) + '">' + esc(m.score) + '%</span>' +
      (parts.mandatory ? '<span class="info match-line">Skills ' + esc(parts.mandatory) + '</span>' : '') +
      ((m.missing || []).length ? '<span class="info match-missing">Missing: ' + esc(m.missing.slice(0, 4).join(', ')) + (m.missing.length > 4 ? '…' : '') + '</span>' : '');
  }

  var timer;
  function readInputs() { return { skills: $('#cdbSkills').val(), location: $('#cdbLocation').val(), min_exp: $('#cdbExp').val() }; }
  $('#cdbSkills,#cdbLocation,#cdbExp').on('input', function () { clearTimeout(timer); timer = setTimeout(function () { search(readInputs()); }, 300); });
  $('#cdbSkills,#cdbLocation,#cdbExp').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); search(readInputs()); } });
  $('#cdbMatch').on('change', function () { search({ match: this.value }); });
  function setSort(name) {
    var s = SORTS[name] || SORTS.recent;
    wantMatch = name === 'match';
    return grid.set({ sort: s[0], dir: s[1] });
  }
  $('#cdbTarget').on('change', function () {
    var cur = sortName(state.sort, state.dir);
    state.requirement = this.value;
    showMatch(!!this.value);
    // v1.8: choosing a requirement ranks the results by match score; clearing it goes back to newest first
    if (this.value && (cur === 'recent' || !state.sort)) return setSort('match');
    if (!this.value && state.sort === 'match') return setSort('recent');
    search({});
  });
  $('#cdbSort').on('change', function () { if (this.value) setSort(this.value); });
  $('#cdbGrid').on('click', 'th.dt-orderable-asc, th.dt-orderable-desc, th.dt-ordering-asc, th.dt-ordering-desc', function () { wantMatch = false; });
  function resetFilters() {
    clearTimeout(timer);
    $.extend(state, { skills: '', match: 'all', location: '', min_exp: '' });
    syncInputs();
    grid.clearFilters();
  }
  $('#cdbReset').on('click', resetFilters);
  $('#cdbResults').on('click', '[data-reset]', resetFilters);
  $('#cdbResults').on('click', '[data-profile]', function () { openProfile(+$(this).data('profile')); });

  function link(profileId, reqId, $btn) {
    if (!reqId) { ATS.toast('Select a requirement to link this candidate to.', 'warn'); return $.Deferred().reject(); }
    if ($btn) ATS.busy($btn, true);
    return ATS.post('ajax/candidate-db.php', { action: 'link', id: profileId, requirement_id: reqId })
      .done(function (r) { ATS.toast(r.message); load(); })
      .fail(function (x) { if (x.status === 409) load(); })
      .always(function () { if ($btn) ATS.busy($btn, false); });
  }

  /* ---------- profile ---------- */
  var present = function (v) { return v != null && String(v).trim() !== ''; };
  var list = function (v) { return String(v || '').split(/[,;|\n]+/).map(function (x) { return x.trim(); }).filter(Boolean); };
  var chips = function (values) { return '<div class="profile-tags">' + values.map(function (v) { return '<span>' + esc(v) + '</span>'; }).join('') + '</div>'; };
  function info(heading, items) {
    var rows = items.filter(function (i) { return present(i[1]); });
    if (!rows.length) return '';
    return '<section><h4>' + heading + '</h4><dl>' + rows.map(function (i) { return '<div><dt>' + i[0] + '</dt><dd>' + (i[2] ? i[2](i[1]) : esc(i[1])) + '</dd></div>'; }).join('') + '</dl></section>';
  }
  function profileMarkup(p, links, director) {
    var skills = list(p.skills);
    var summary = [p.designation, p.company].filter(present).map(esc).join(' · ');
    var basics = [present(p.experience) ? 'Experience: ' + p.experience + (/^\d+(\.\d+)?$/.test(String(p.experience).trim()) ? ' years' : '') : '', p.current_location].filter(present);
    var linkOpts = (cfg.requirements || []).filter(function (r) { return !links.some(function (l) { return +l.requirement_id === +r.id; }); });
    return '<div class="profile-content">' +
      (summary ? '<p class="profile-summary">' + summary + '</p>' : '') + (basics.length ? chips(basics) : '') +
      info('Contact', [['Email', p.email], ['Mobile', p.phone], ['Alternate number', p.alternate_phone]]) +
      (skills.length ? '<section><h4>Skills</h4>' + chips(skills.slice(0, 8)) +
        (skills.length > 8 ? '<details><summary>More skills (' + (skills.length - 8) + ')</summary>' + chips(skills.slice(8)) + '</details>' : '') + '</section>' : '') +
      info('Professional details', [['Role', p.job_role, ATS.roleHL], ['Functional area', p.functional_area], ['Industry', p.industry], ['Previous designation', p.previous_designation],
        ['Availability', p.notice_period], ['Certification', p.certification], ['Preferred locations', list(p.preferred_locations).join(', ')]]) +
      info('Education', [['Qualification', p.education]]) +
      (present(p.profile_title) ? '<details class="profile-title"><summary>Original profile title</summary><p>' + esc(p.profile_title) + '</p></details>' : '') +
      info('Notes', [['Recruiter notes', p.notes]]) +
      (director ? info('Additional details <span class="tag grey">HR Director only</span>', [['Salary in lakhs', p.salary_lakhs], ['Date of birth', p.dob || ''], ['Gender', p.gender]]) : '') +
      '<section><h4>Requirement history</h4>' + (links.length ? '<div class="tablewrap"><table><thead><tr><th>Requirement</th><th>Tracker ID</th><th>Candidate status</th><th>Latest submission</th><th>Recruiter</th><th>Linked</th></tr></thead><tbody>' +
        links.map(function (l) {
          return '<tr><td>' + (l.req_code ? '<b>' + esc(l.req_code) + '</b><br>' + ATS.roleHL(l.title) : '<span class="muted">Not linked to a requirement</span>') + '</td>' +
            '<td>' + (l.can_open ? '<a href="' + ATS.url('modules/candidates/index.php?view=' + l.id) + '">' + esc(l.cand_code) + '</a>' : esc(l.cand_code)) + '</td>' +
            '<td>' + ATS.statusTag(l.status) + '</td><td>' + (l.submission_status ? ATS.statusTag(l.submission_status) : '<span class="muted">—</span>') + '</td>' +
            '<td>' + ATS.recHL(l.recruiter_name) + '</td><td>' + ATS.fmtDate(l.created_at) + '</td></tr>';
        }).join('') + '</tbody></table></div>' : '<p class="muted">Not linked to any requirement yet.</p>') +
      (cfg.canLink && linkOpts.length ? '<div class="cdb-linkrow"><select id="profileLinkReq" aria-label="Requirement"><option value="">Choose a requirement</option>' +
        linkOpts.map(function (r) { return '<option value="' + r.id + '"' + (String(r.id) === String(state.requirement) ? ' selected' : '') + '>' + esc(r.label) + '</option>'; }).join('') +
        '</select><button class="primary" type="button" id="profileLinkBtn">Add to Requirement</button></div>' : '') + '</section>' +
      '<p class="info">' + esc(p.profile_code) + ' · Added ' + ATS.fmtDate(p.created_at, true) + ' · Source: ' + esc({ manual: 'Added manually', excel: 'Excel import', tracker: 'Candidate Tracker', migrated: 'Existing candidate' }[p.source] || p.source) + '</p></div>';
  }
  function openProfile(id) {
    ATS.get('ajax/candidate-db.php', { action: 'get', id: id }).done(function (d) {
      var p = d.row, btns = [];
      if (cfg.canEdit) btns.push($('<button class="primary" type="button">Edit</button>').on('click', function () { document.getElementById('detailModal').close(); openForm(p); }));
      ATS.showDetail(p.full_name, profileMarkup(p, d.links || [], d.director), btns);
      $('#profileLinkBtn').on('click', function () {
        var $b = $(this);
        link(p.id, +$('#profileLinkReq').val(), $b).done(function () { openProfile(p.id); });
      });
    });
  }

  /* ---------- add / edit ---------- */
  var groups = [['top', 'Candidate'], ['contact', 'Contact'], ['skills', 'Skills'], ['professional', 'Professional details'], ['education', 'Education'], ['title', 'Original profile title'], ['notes', 'Notes'], ['private', 'Additional details (HR Director only)']];
  function openForm(p) {
    var dlg = document.getElementById('modal');
    $('#modalTitle').text(p ? 'Edit Candidate · ' + p.profile_code : 'Add Candidate');
    var html = groups.map(function (g) {
      var fs = (cfg.fields || []).filter(function (f) { return f.group === g[0]; });
      if (!fs.length) return '';
      return '<h4 class="wide form-group-title">' + esc(g[1]) + '</h4>' + fs.map(function (f) {
        var v = p ? (p[f.name] == null ? '' : p[f.name]) : '', wide = f.type === 'textarea' ? ' wide' : '';
        var req = f.name === 'full_name' ? ' required' : '';
        var input = f.type === 'textarea' ? '<textarea name="' + f.name + '" rows="' + (f.name === 'skills' ? 4 : 2) + '" maxlength="' + f.max + '">' + esc(v) + '</textarea>'
          : '<input name="' + f.name + '" type="' + (f.type === 'email' ? 'email' : f.type === 'phone' ? 'tel' : 'text') + '" maxlength="' + f.max + '" value="' + esc(v) + '"' + (f.type === 'date' ? ' placeholder="DD-MM-YYYY"' : '') + req + '>';
        return '<label class="' + wide + '" data-field="' + f.name + '">' + esc(f.label) + (req ? ' *' : '') + input + '</label>';
      }).join('');
    }).join('');
    if (!p && cfg.canLink && (cfg.requirements || []).length) {
      html += '<h4 class="wide form-group-title">Requirement</h4><label class="wide" data-field="requirement_id">Link to requirement (optional)<select name="requirement_id"><option value="">— Database only —</option>' +
        cfg.requirements.map(function (r) { return '<option value="' + r.id + '"' + (String(r.id) === String(state.requirement) ? ' selected' : '') + '>' + esc(r.label) + '</option>'; }).join('') + '</select></label>';
    }
    $('#formFields').html(html);
    $('#formAlert').addClass('hidden');
    var $form = $('#entryForm');
    $form.off('submit').on('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(this);
      fd.append('action', 'save'); fd.append('id', p ? p.id : 0);
      var $btn = $('#formSave'); ATS.busy($btn, true);
      ATS.post('ajax/candidate-db.php', fd).done(function (r) {
        dlg.close(); ATS.toast(r.message); load();
        if (p) openProfile(p.id);
      }).fail(function (x) {
        var r = x.responseJSON || {};
        if (x.status === 422) ATS.showErrors($form, r.errors, r.message);
        if (x.status === 409 && r.duplicates) {
          $('#formAlert').removeClass('hidden').html(esc(r.message) + '<ul class="dup-list">' + r.duplicates.map(function (d) {
            return '<li><button type="button" class="link" data-dup="' + d.id + '">' + esc(d.profile_code + ' · ' + d.full_name) + '</button>' +
              (d.designation || d.current_location ? ' <span class="info">' + esc([d.designation, d.current_location].filter(Boolean).join(' · ')) + '</span>' : '') + '</li>';
          }).join('') + '</ul>');
        }
      }).always(function () { ATS.busy($btn, false); });
    });
    dlg.showModal();
  }
  $(document).on('click', '[data-dup]', function () { document.getElementById('modal').close(); openProfile(+$(this).data('dup')); });
  $('#cdbAdd').on('click', function () { openForm(null); });

  /* ---------- Excel import (read in the browser, checked and saved on the server) ---------- */
  var reader = null;
  var norm = function (v) { return String(v == null ? '' : v).toLowerCase().replace(/\s+/g, ' ').trim(); };

  // Reads the standard XLSX package parts: workbook, sheet relationships, shared strings and sheet cells.
  async function workbook(file) {
    var buf = await file.arrayBuffer(), view = new DataView(buf), bytes = new Uint8Array(buf), decode = new TextDecoder();
    var u16 = function (i) { return view.getUint16(i, true); }, u32 = function (i) { return view.getUint32(i, true); };
    var tail = bytes.length - 22;
    while (tail >= 0 && tail >= bytes.length - 65557 && u32(tail) !== 0x06054b50) tail--;
    if (tail < 0 || u32(tail) !== 0x06054b50) throw Error('Please choose a standard .xlsx workbook (in Excel: File → Save As → Excel Workbook).');
    var parts = new Map(), pos = u32(tail + 16);
    for (var i = 0; i < u16(tail + 10); i++) {
      var len = u16(pos + 28);
      parts.set(decode.decode(bytes.subarray(pos + 46, pos + 46 + len)), [u32(pos + 42), u32(pos + 20), u16(pos + 10)]);
      pos += 46 + len + u16(pos + 30) + u16(pos + 32);
    }
    async function xml(path) {
      var part = parts.get(path);
      if (!part) throw Error('The workbook is missing ' + path + '.');
      var begin = part[0] + 30 + u16(part[0] + 26) + u16(part[0] + 28);
      var blob = new Blob([bytes.subarray(begin, begin + part[1])]);
      var str = part[2] === 0 ? await blob.text() : await new Response(blob.stream().pipeThrough(new DecompressionStream('deflate-raw'))).text();
      var doc = new DOMParser().parseFromString(str, 'application/xml');
      if (doc.querySelector('parsererror')) throw Error('Invalid workbook XML.');
      return doc;
    }
    var book = await xml('xl/workbook.xml'), rels = await xml('xl/_rels/workbook.xml.rels');
    var refs = new Map(Array.from(rels.getElementsByTagName('Relationship')).map(function (x) {
      return [x.getAttribute('Id'), new URL(x.getAttribute('Target'), 'https://book.invalid/xl/').pathname.slice(1)];
    }));
    var sheets = Array.from(book.getElementsByTagName('sheet')).map(function (s) {
      return { name: s.getAttribute('name'), path: refs.get(s.getAttribute('r:id') || s.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')) };
    });
    var shared = parts.has('xl/sharedStrings.xml') ? Array.from((await xml('xl/sharedStrings.xml')).getElementsByTagName('si')).map(function (n) {
      return Array.from(n.getElementsByTagName('t')).filter(function (t) { return t.parentNode.nodeName !== 'rPh'; }).map(function (t) { return t.textContent; }).join('');
    }) : [];
    var pr = book.getElementsByTagName('workbookPr')[0];
    return {
      sheets: sheets,
      epoch: pr && (pr.getAttribute('date1904') === '1' || pr.getAttribute('date1904') === 'true') ? 24107 : 25569,
      rows: async function (index) {
        var sheet = await xml(sheets[index].path);
        return Array.from(sheet.getElementsByTagName('row')).map(function (row) {
          var cells = [];
          Array.from(row.getElementsByTagName('c')).forEach(function (c, n) {
            var ref = c.getAttribute('r'), col = 0;
            if (ref) { var letters = ref.match(/^[A-Z]+/)[0]; for (var k = 0; k < letters.length; k++) col = col * 26 + letters.charCodeAt(k) - 64; } else col = n + 1;
            var v = c.getElementsByTagName('v')[0], t = c.getAttribute('t'), val = v ? v.textContent : '';
            if (t === 's') val = shared[Number(val)] || '';
            else if (t === 'inlineStr') { var is = c.getElementsByTagName('is')[0]; val = is ? is.textContent : ''; }
            else if (!t && /^-?\d+(\.\d+)?E\+\d+$/i.test(val)) val = Number(val).toFixed(0); // long phone numbers
            cells[col - 1] = val;
          });
          return { num: +row.getAttribute('r') || 0, cells: cells };
        });
      }
    };
  }

  // Same contact keys as the server (cdb_email_key / cdb_phone_key), for duplicates inside the file
  var ALIAS = {
    email: ['email id', 'email', 'e-mail', 'email address'],
    phone: ['mobile number', 'mobile', 'mobile no', 'mobile no.', 'phone', 'phone number', 'contact number'],
    alt: ['secondary number', 'alternate number', 'alternate phone', 'alternate mobile', 'alternate mobile number', 'other number']
  };
  var emailKey = function (v) { v = String(v || '').trim().toLowerCase(); return v ? 'e:' + v : null; };
  var phoneKey = function (v) { var d = String(v || '').replace(/\D+/g, ''); if (d.length < 6) return null; return 'p:' + (d.length > 10 ? d.slice(-10) : d); };

  var sheet = null;   // { headers, rows: [[rowNo, cells]], fileReview: [[rowNo, reason]], total, file }
  var busy = false, cancelled = false;
  var post = function (fd) { return new Promise(function (ok, bad) { ATS.post('ajax/candidate-db.php', fd).done(ok).fail(function (x) { bad(new Error((x.responseJSON || {}).message || ('Server error ' + x.status))); }); }); };
  var fmt = function (n) { return Number(n).toLocaleString('en-IN'); };

  function summaryHtml(r, committed) {
    var review = sheet.fileReview.concat(r.review).sort(function (a, b) { return a[0] - b[0]; });
    return '<p><b>' + r.columns.length + ' mapped columns:</b> ' + esc(r.columns.join(', ')) + '</p>' +
      (r.ignored_columns.length ? '<p class="info">Not imported (unknown headings): ' + esc(r.ignored_columns.join(', ')) + '</p>' : '') +
      (committed ? '<div class="msg-ok">Imported ' + fmt(r.imported) + ' profiles. Skipped ' + fmt(review.length) + ' rows.</div>'
        : '<p><b>Rows in sheet: ' + fmt(sheet.total) + ' · Ready: ' + fmt(r.ready) + '</b> · Skipped / review: ' + fmt(review.length) + '</p>') +
      (review.length ? '<p><button type="button" class="secondary" id="xlsSkippedCsv">Download skipped rows (CSV)</button></p><ul class="timeline">' +
        review.slice(0, 50).map(function (x) { return '<li>Row ' + x[0] + ' — ' + esc(x[1]) + '</li>'; }).join('') +
        (review.length > 50 ? '<li>… and ' + fmt(review.length - 50) + ' more (see the CSV)</li>' : '') + '</ul>' : '') +
      (!committed && r.preview.length ? '<p><b>Preview (first ' + r.preview.length + ' ready)</b></p><ul class="timeline">' + r.preview.map(function (p) {
        return '<li>' + esc(Object.keys(p).map(function (k) { var f = (cfg.fields || []).filter(function (x) { return x.name === k; })[0]; return (f ? f.label : k) + ': ' + p[k]; }).join(' · ')) + '</li>';
      }).join('') + '</ul>' : '');
  }
  $(document).on('click', '#xlsSkippedCsv', function () {
    var review = sheet.fileReview.concat(sheet.lastReview || []).sort(function (a, b) { return a[0] - b[0]; });
    var csv = 'Row,Reason\r\n' + review.map(function (x) { return x[0] + ',"' + String(x[1]).replace(/"/g, '""') + '"'; }).join('\r\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
    a.download = 'skipped-rows-' + (sheet.file || 'import').replace(/\.xlsx$/i, '') + '.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
  });

  /** Sends the sheet to the server in parts (any number of rows). commit = false only checks. */
  async function runChunks(commit) {
    var size = cfg.chunk || 500, total = sheet.rows.length;
    var acc = { columns: [], ignored_columns: [], ready: 0, imported: 0, review: [], preview: [] };
    var batch = commit ? (new Date().toISOString().replace(/\D/g, '').slice(0, 14) + '-' + Math.random().toString(36).slice(2, 8)) : '';
    busy = true; cancelled = false;
    try {
      for (var i = 0; i < total; i += size) {
        if (cancelled) throw new Error('Stopped. ' + (commit ? fmt(acc.imported) + ' profiles were already imported; importing the same file again skips them as duplicates.' : ''));
        $('#xlsPreview').html('<p>' + (commit ? 'Importing' : 'Checking') + ' rows ' + fmt(i + 1) + '–' + fmt(Math.min(i + size, total)) + ' of ' + fmt(total) + '…</p>' +
          '<progress max="' + total + '" value="' + i + '" style="width:100%"></progress>' + (commit ? '<p class="info">Keep this window open until it finishes.</p>' : ''));
        var fd = new FormData();
        fd.append('action', 'import'); fd.append('payload', JSON.stringify({ headers: sheet.headers, rows: sheet.rows.slice(i, i + size) }));
        if (commit) { fd.append('commit', '1'); fd.append('batch', batch); }
        var r;
        try { r = await post(fd); } catch (e) {
          throw new Error(e.message + (commit && acc.imported ? ' ' + fmt(acc.imported) + ' profiles were imported before this. Importing the same file again skips them as duplicates.' : ''));
        }
        if (!acc.columns.length) { acc.columns = r.columns; acc.ignored_columns = r.ignored_columns; }
        acc.ready += r.ready; acc.imported += r.imported; acc.review = acc.review.concat(r.review);
        if (acc.preview.length < 3) acc.preview = acc.preview.concat(r.preview).slice(0, 3);
      }
      sheet.lastReview = acc.review;
      if (commit) {
        var fd2 = new FormData(); fd2.append('action', 'import'); fd2.append('finished', '1'); fd2.append('batch', batch);
        fd2.append('skipped', sheet.fileReview.length + acc.review.length); fd2.append('file', sheet.file || '');
        try { await post(fd2); } catch (e) { /* the profiles are saved; only the log line failed */ }
      }
      return acc;
    } finally { busy = false; }
  }

  async function previewSheet() {
    sheet = null; $('#xlsCommit').prop('disabled', true); $('#xlsPreview').text('Reading worksheet…');
    try {
      var rows = await reader.rows(Number($('#xlsSheet').val()));
      var hi = rows.findIndex(function (r) { return r.cells.some(function (c) { return ['candidate name', 'name', 'full name'].indexOf(norm(c)) !== -1; }); });
      if (hi < 0) throw Error('“Candidate Name” heading not found in this sheet.');
      var headers = Array.from(rows[hi].cells, function (c) { return c == null ? '' : String(c); });
      var col = function (names) { return headers.findIndex(function (h) { return names.indexOf(norm(h)) !== -1; }); };
      var ci = { email: col(ALIAS.email), phone: col(ALIAS.phone), alt: col(ALIAS.alt) };
      var dobCols = headers.map(function (h, i) { return ['dob', 'date of birth', 'date of birth (dd-mm-yyyy)', 'birth date'].indexOf(norm(h)) !== -1 ? i : -1; }).filter(function (i) { return i >= 0; });
      var seen = new Map(), keep = [], fileReview = [], total = 0;
      rows.slice(hi + 1).forEach(function (r) {
        var cells = Array.from(r.cells, function (c) { return c == null ? '' : String(c); });
        if (!cells.some(function (c) { return c.trim() !== ''; })) return;
        total++;
        dobCols.forEach(function (i) { if (/^\d{4,5}(\.\d+)?$/.test(cells[i] || '')) cells[i] = new Date((Math.floor(Number(cells[i])) - reader.epoch) * 86400000).toISOString().slice(0, 10); });
        var keys = [ci.email >= 0 ? emailKey(cells[ci.email]) : null, ci.phone >= 0 ? phoneKey(cells[ci.phone]) : null, ci.alt >= 0 ? phoneKey(cells[ci.alt]) : null].filter(Boolean);
        var dup = keys.map(function (k) { return seen.get(k); }).filter(Boolean)[0];
        if (dup) { fileReview.push([r.num, 'Possible duplicate of row ' + dup + ' in this file']); return; }
        keys.forEach(function (k) { seen.set(k, r.num); });
        keep.push([r.num, cells]);
      });
      if (!total) throw Error('This sheet has no candidate rows under the headings.');
      sheet = { headers: headers, rows: keep, fileReview: fileReview, total: total, file: ($('#xlsFile')[0].files[0] || {}).name };
      var r = await runChunks(false);
      $('#xlsPreview').html(summaryHtml(r, false));
      $('#xlsCommit').prop('disabled', !r.ready);
    } catch (e) { $('#xlsPreview').html('<div class="msg-err">' + esc(e.message) + '</div>'); }
  }
  $('#cdbImport').on('click', function () { document.getElementById('importDialog').showModal(); });
  $('#importDialog').on('close', function () { if (busy) { cancelled = true; ATS.toast('Import stopped after the current part.', 'warn'); } });
  $('#xlsFile').on('change', async function () {
    $('#xlsCommit').prop('disabled', true); $('#xlsSheet').empty(); $('#xlsPreview').text('Opening workbook…');
    if (!this.files[0]) { $('#xlsPreview').text('Select a workbook to preview the import.'); return; }
    try {
      reader = await workbook(this.files[0]);
      reader.sheets.forEach(function (s, i) { $('#xlsSheet').append(new Option(s.name, i)); });
      await previewSheet();
    } catch (err) { $('#xlsPreview').html('<div class="msg-err">Could not read this workbook. ' + esc(err.message) + '</div>'); }
  });
  $('#xlsSheet').on('change', function () { if (!busy) previewSheet(); });
  $('#xlsCommit').on('click', async function () {
    if (!sheet || busy) return;
    var $b = $(this);
    ATS.busy($b, true);
    try {
      var r = await runChunks(true);
      $('#xlsPreview').html(summaryHtml(r, true));
      ATS.toast('Imported ' + fmt(r.imported) + ' profiles.');
      $('#xlsFile').val(''); $('#xlsSheet').empty(); load();
      ATS.busy($b, false); $b.prop('disabled', true);
    } catch (e) {
      $('#xlsPreview').html('<div class="msg-err">' + esc(e.message) + '</div>'); load();
      ATS.busy($b, false); $b.prop('disabled', true);
    }
  });

  /* ---------- start: ?requirement=ID (from Requirements) and ?profile=ID ---------- */
  var qs = new URLSearchParams(location.search);
  var start = /^\d+$/.test(qs.get('requirement') || '')
    ? ATS.get('ajax/candidate-db.php', { action: 'prefill', requirement: qs.get('requirement') }).then(function (p) {
        state = $.extend(state, { skills: p.skills, location: p.location, min_exp: p.min_exp, requirement: String(p.requirement), sort: 'match', dir: 'desc' });
      }, function () { return $.Deferred().resolve(); })
    : $.Deferred().resolve();
  start.always(function () {
    syncInputs(); startGrid();
    // If the first list request fails or is very slow, still let the user add a candidate
    setTimeout(markReady, 8000);
    if (/^\d+$/.test(qs.get('profile') || '')) openProfile(+qs.get('profile'));
  });
})(jQuery);

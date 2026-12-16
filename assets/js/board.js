/* Pipeline board (v1.8.0): one column per submission status; drag a card (or use "Move to") to change the status. */
(function ($) {
  'use strict';
  var ATS = window.ATS, esc = ATS.esc, cfg = ATS.config || {}, rows = [], dragId = null;
  var canEdit = !!(cfg.can && cfg.can.edit);
  var qs = new URLSearchParams(location.search);

  $('#boardReq').append((cfg.requirements || []).map(function (r) {
    return '<option value="' + r.id + '">' + esc(r.label) + (r.status !== 'Active' ? ' (' + esc(r.status) + ')' : '') + '</option>';
  }).join(''));
  if (/^\d+$/.test(qs.get('requirement') || '')) $('#boardReq').val(qs.get('requirement'));
  try { $('#boardHideClosed').prop('checked', localStorage.getItem('ats_board_hide') === '1'); } catch (e) { /* storage blocked */ }

  function card(r) {
    var reqAll = !$('#boardReq').val();
    var due = r.followup_date && r.followup_date <= new Date().toISOString().slice(0, 10) && ['Rejected', 'Joined'].indexOf(r.status) === -1;
    var iv = r.next_interview ? String(r.next_interview).split('|') : null;
    return '<article class="bcard" data-id="' + esc(r.id) + '"' + (canEdit ? ' draggable="true"' : '') + '>' +
      '<button type="button" class="link bcard-name" data-open="' + esc(r.id) + '">' + esc(r.candidate_name) + '</button>' +
      '<div class="info">' + esc(r.sub_code) + (reqAll ? ' · ' + esc(r.requirement_code) : '') + ' · ' + esc(r.client_name) + '</div>' +
      (iv ? '<div class="iv-next">' + esc(iv[1]) + ' · ' + ATS.fmtDate(iv[0], true) + '</div>' : '') +
      (r.followup_date ? '<div class="info' + (due ? ' danger' : '') + '">Follow-up ' + ATS.fmtDate(r.followup_date) + '</div>' : '') +
      (r.client_emailed_at ? '<div class="info">✉ Sent to client ' + ATS.fmtDate(r.client_emailed_at) + '</div>' : '') +
      '<div class="bcard-foot"><span class="info">' + esc(r.recruiter_name || 'Unassigned') + '</span>' +
      ATS.contactButtons({ id: r.candidate_id, name: r.candidate_name, phone: r.candidate_phone, email: r.candidate_email, role: r.requirement_title }) + '</div>' +
      (canEdit ? '<select class="bcard-move" aria-label="Move ' + esc(r.candidate_name) + ' to"><option value="">Move to…</option>' +
        cfg.statuses.filter(function (s) { return s !== r.status; }).map(function (s) { return '<option>' + esc(s) + '</option>'; }).join('') + '</select>' : '') +
      '</article>';
  }
  function render() {
    var q = ($('#boardSearch').val() || '').toLowerCase(), hide = $('#boardHideClosed').is(':checked');
    var list = rows.filter(function (r) {
      return !q || [r.candidate_name, r.recruiter_name, r.client_name, r.sub_code, r.requirement_code].join(' ').toLowerCase().indexOf(q) !== -1;
    });
    $('#boardCols').html(cfg.statuses.filter(function (s) { return !hide || (s !== 'Rejected' && s !== 'Joined'); }).map(function (s) {
      var cards = list.filter(function (r) { return r.status === s; });
      return '<section class="bcol" data-status="' + esc(s) + '"><header>' + ATS.statusTag(s) + '<b>' + cards.length + '</b></header>' +
        '<div class="bcol-body">' + (cards.map(card).join('') || '<p class="muted bcol-empty">' + (canEdit ? 'Drop a card here' : 'None') + '</p>') + '</div></section>';
    }).join(''));
  }
  function load() {
    $('#boardCols').addClass('loading');
    ATS.get('ajax/crud.php', { module: 'submissions', action: 'board', requirement_id: $('#boardReq').val() }).done(function (d) {
      rows = d.rows || [];
      $('#boardNote').text(rows.length + ' submission' + (rows.length === 1 ? '' : 's') + (d.limited ? ' (newest 600 shown; choose a requirement to see all of its submissions)' : '') +
        (canEdit ? ' · Drag a card to another column, or use “Move to”.' : ''));
      render();
    }).always(function () { $('#boardCols').removeClass('loading'); });
  }
  function move(id, status) {
    var r = rows.filter(function (x) { return +x.id === +id; })[0];
    if (!r || !status || r.status === status) return;
    var old = r.status;
    r.status = status; render(); // move at once; put it back if the server refuses
    ATS.post('ajax/crud.php', { module: 'submissions', action: 'status', id: id, status: status }).done(function (res) {
      ATS.toast(r.candidate_name + ': ' + old + ' → ' + status);
      if (res.row) $.extend(r, res.row);
      // Moved to Interview without an interview on record: offer to schedule it straight away
      if (status === 'Interview' && !r.next_interview && ATS.openInterviewForm) ATS.openInterviewForm(r, null, function () { load(); });
      if (status === 'Joined' && ATS.offerPlacement) ATS.offerPlacement(r, function () { load(); }); // v1.9
    }).fail(function () { r.status = old; render(); });
  }

  if (canEdit) {
    $('#boardCols').on('dragstart', '.bcard', function (e) {
      dragId = $(this).data('id'); $(this).addClass('dragging');
      e.originalEvent.dataTransfer.effectAllowed = 'move';
      try { e.originalEvent.dataTransfer.setData('text/plain', String(dragId)); } catch (x) { /* old browsers */ }
    }).on('dragend', '.bcard', function () { $(this).removeClass('dragging'); $('.bcol').removeClass('drop'); dragId = null; })
      .on('dragover', '.bcol', function (e) { if (dragId) { e.preventDefault(); $(this).addClass('drop'); } })
      .on('dragleave', '.bcol', function (e) { if (!this.contains(e.originalEvent.relatedTarget)) $(this).removeClass('drop'); })
      .on('drop', '.bcol', function (e) { e.preventDefault(); $(this).removeClass('drop'); if (dragId) move(dragId, $(this).data('status')); })
      .on('change', '.bcard-move', function () { move($(this).closest('.bcard').data('id'), this.value); });
  }
  $('#boardCols').on('click', '[data-open]', function () { ATS.viewRecord(cfg, $(this).data('open'), { load: load }); });
  $('#boardReq').on('change', function () {
    var u = new URL(location.href);
    if (this.value) u.searchParams.set('requirement', this.value); else u.searchParams.delete('requirement');
    history.replaceState(null, '', u); load();
  });
  $('#boardSearch').on('input', render);
  $('#boardHideClosed').on('change', function () { try { localStorage.setItem('ats_board_hide', this.checked ? '1' : '0'); } catch (e) { /* ignore */ } render(); });
  $(load);
})(jQuery);

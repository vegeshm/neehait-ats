/* v1.9.9: DataTables (assets/plugins/datatables, 2.1.8) for the Client Requirements and
   Candidate Tracker lists, with a search box or drop-down under every column header.
   Paging, sorting and searching run on the server (ajax/crud.php action=list), so the
   recruiter scope, permissions and CSV export work exactly as before.
   ATS.DTGrid has the same interface as ATS.DataTable (load, set, state, data, $el),
   so the toolbar, row actions and bulk actions in app.js keep working unchanged. */
(function ($) {
  'use strict';
  var ATS = window.ATS = window.ATS || {};
  var esc = function (x) {
    return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };

  /* Column filter per module, keyed by the column's sort key.
     text: request parameter for a "contains" search; select: uses one of the page's
     existing filters (status, client, recruiter, requirement, last contact); date: from/to. */
  var FILTERS = {
    requirements: {
      code: { type: 'text', param: 'f_requirement', ph: 'ID or job title' },
      client: { type: 'text', param: 'f_client', ph: 'Client name', hides: ['client_id'] },
      end_client: { type: 'text', param: 'f_end_client', ph: 'End client' },
      payroll: { type: 'text', param: 'f_payroll', ph: 'Payroll' },
      location: { type: 'text', param: 'f_location', ph: 'City or mode' },
      certification: { type: 'text', param: 'f_certification', ph: 'Certification' },
      recruiter: { type: 'select', param: 'recruiter_id', all: 'All', fallback: { type: 'text', param: 'f_recruiter', ph: 'Recruiter' } },
      created: { type: 'date', param: 'created' },
      updated: { type: 'date', param: 'updated' }, // v1.9.30: Updated column (edited requirements only)
      status: { type: 'select', param: 'status', all: 'All' }
    },
    candidates: {
      name: { type: 'text', param: 'f_candidate', ph: 'Name, email, phone' },
      requirement: { type: 'text', param: 'f_role', ph: 'ID, title or client', hides: ['requirement_id'] },
      experience: { type: 'text', param: 'f_experience', ph: 'e.g. 5' },
      created: { type: 'date', param: 'created' }, // v1.9.16: Created Date column (replaces Certification in the list)
      notice: { type: 'text', param: 'f_notice', ph: 'e.g. 30' },
      status: { type: 'select', param: 'status', all: 'All' },
      recruiter: { type: 'select', param: 'recruiter_id', all: 'All', fallback: { type: 'text', param: 'f_recruiter', ph: 'Recruiter' } },
      contacted: { type: 'select', param: 'contact', all: 'Any' }
    },
    // v1.9.17: Candidate Database (ajax/candidate-db.php action=list)
    candidate_database: {
      name: { type: 'text', param: 'f_candidate', ph: 'Name, code, email, phone' },
      designation: { type: 'text', param: 'f_designation', ph: 'Designation, company, skill' },
      location: { type: 'text', param: 'f_location', ph: 'City' },
      experience: { type: 'text', param: 'f_experience', ph: 'e.g. 5 or 5+' },
      created: { type: 'date', param: 'created' }
    }
  };

  /** Resolves the filter of each column for this page (selects need the page's filter options). */
  function filterSpecs(cfg, columns) {
    var map = FILTERS[cfg.module] || {}, byName = {};
    (cfg.filters || []).forEach(function (f) { byName[f.name] = f; });
    return columns.map(function (c) {
      var f = c.sort && map[c.sort];
      if (!f) return null;
      if (f.type === 'select') {
        if (byName[f.param]) return $.extend({}, f, { options: byName[f.param].options, label: byName[f.param].label });
        return f.fallback || null;
      }
      return f;
    });
  }
  /** Request parameters the column filters own (the toolbar does not repeat these drop-downs). */
  ATS.DTGrid = function (opts) {
    this.opts = $.extend({ params: {}, empty: 'No records found.' }, opts);
    this.cfg = opts.cfg;
    this.state = $.extend({ page: 1, sort: null, dir: null, dt: 1 }, this.opts.params);
    this.$el = $(opts.el);
    this.$panel = this.$el.closest('.panel');
    this.data = { rows: [] };
    this.specs = filterSpecs(this.cfg, this.opts.columns);
  };
  ATS.DTGrid.ownedParams = function (cfg) {
    var cols = ATS.columnsFor(cfg.module, cfg);
    var out = [];
    filterSpecs(cfg, cols).forEach(function (f) {
      if (!f) return;
      if (f.type === 'date') out.push(f.param + '_from', f.param + '_to'); else out.push(f.param);
      if (f.hides) out.push.apply(out, f.hides);
    });
    return out;
  };
  ATS.DTGrid.supports = function (mod) { return !!FILTERS[mod] && !!($.fn.dataTable || $.fn.DataTable); };

  ATS.DTGrid.prototype.filterCell = function (f, title) {
    if (!f) return '<th data-dt-order="disable" class="dt-filter dt-filter-none"></th>';
    var v = this.state, h;
    if (f.type === 'text') {
      h = '<input type="search" class="col-filter" data-param="' + esc(f.param) + '" placeholder="' + esc(f.ph || 'Search') + '" aria-label="Search ' + esc(f.ph || '') + '" value="' + esc(v[f.param] || '') + '">';
    } else if (f.type === 'select') {
      h = '<select class="col-filter" data-param="' + esc(f.param) + '" aria-label="' + esc(f.label || 'Filter') + '"><option value="">' + esc(f.all || 'All') + '</option>' +
        f.options.map(function (o) { return '<option value="' + esc(o.value) + '"' + (String(v[f.param] || '') === String(o.value) ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('') + '</select>';
    } else {
      // Date: quick ranges, or "Custom range" which shows From / To boxes
      var from = v[f.param + '_from'] || '', to = v[f.param + '_to'] || '', custom = !!(from || to);
      h = '<select class="col-range" data-range="' + esc(f.param) + '" aria-label="' + esc((title || 'Created') + ' date range') + '"><option value="">Any date</option>' +
        [['0', 'Today'], ['7', 'Last 7 days'], ['30', 'Last 30 days'], ['90', 'Last 90 days'], ['custom', 'Custom range…']]
          .map(function (o) { return '<option value="' + o[0] + '"' + (custom && o[0] === 'custom' ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select>' +
        '<div class="col-dates"' + (custom ? '' : ' hidden') + '><input type="date" class="col-filter" data-param="' + esc(f.param) + '_from" aria-label="From date" title="From" value="' + esc(from) + '">' +
        '<input type="date" class="col-filter" data-param="' + esc(f.param) + '_to" aria-label="To date" title="To" value="' + esc(to) + '"></div>';
    }
    return '<th data-dt-order="disable" class="dt-filter" data-label="' + esc(title || '') + '">' + h + '</th>';
  };

  ATS.DTGrid.prototype.init = function () {
    var self = this, o = this.opts, cols = o.columns;
    var head = cols.map(function (c) { return '<th' + (c.cls ? ' class="' + c.cls + '"' : '') + '>' + (c.head || esc(c.title || '')) + '</th>'; }).join('');
    var filters = this.specs.map(function (f, i) { return self.filterCell(f, cols[i].title); }).join('');
    this.$el.html('<div class="tablewrap"><table class="ats-dt' + (o.cards ? ' resp-table' : '') + '" style="width:100%"><thead><tr class="dt-head">' + head +
      '</tr><tr class="dt-filters">' + filters + '</tr></thead><tbody></tbody></table></div>');
    var per = +(this.cfg.rowsPerPage || 10), menu = [10, 25, 50, 100];
    if (menu.indexOf(per) === -1) { menu.push(per); menu.sort(function (a, b) { return a - b; }); }

    this.dt = new $.fn.dataTable.Api(this.$el.find('table').DataTable({
      serverSide: true, processing: false, searching: false, autoWidth: false, orderMulti: false,
      // v1.9.12: with no sort chosen yet, the module's default (Requirements v1.9.30: Updated = latest activity first) shows as the sorted column
      order: this.state.sort ? this.orderFor(this.state.sort, this.state.dir) : (this.cfg.defaultSort ? this.orderFor(this.cfg.defaultSort.key, this.cfg.defaultSort.dir) : []),
      pageLength: per, lengthMenu: menu,
      layout: { topStart: null, topEnd: null, bottomStart: 'info', bottomEnd: ['paging', 'pageLength'] },
      language: { info: 'Showing _START_–_END_ of _TOTAL_', infoEmpty: 'No records', infoFiltered: '(filtered from _MAX_)', lengthMenu: 'Rows _MENU_',
        // v1.9.20: plain-text messages get the shared empty state (filtered empty has a Clear filters button)
        emptyTable: /</.test(o.empty) ? o.empty : ATS.emptyState(false, o.empty),
        zeroRecords: o.zero && /</.test(o.zero) ? o.zero : ATS.emptyState(true, '', o.zero || 'No records match these filters.'),
        paginate: { first: '«', previous: '‹', next: '›', last: '»' } },
      columns: cols.map(function (c) {
        return { data: null, name: c.sort || '', orderable: !!c.sort, type: 'string', className: c.cls || '', defaultContent: '', visible: c.visible !== false,
          render: function (d, type, row) { return type === 'display' ? c.render(row) : ''; } };
      }),
      createdRow: function (tr, row) {
        tr.setAttribute('data-id', row.id);
        if (self.selected && self.selected[row.id]) tr.className += ' selected';
        $(tr).children('td').each(function (i) { if (cols[i] && cols[i].title) this.setAttribute('data-label', cols[i].title); });
      },
      ajax: function (d, callback) { self.fetch(d, callback); }
    }));
    // v1.9.23: after every draw, words from the search box and the text column filters get a yellow highlight
    this.dt.on('draw', function () { self.highlight(); });
    this.bindFilters();
  };

  /** v1.9.23: text request parameters whose words are highlighted (number boxes such as Experience are left out). */
  ATS.DTGrid.prototype.hlKeys = function () {
    var keys = ['q', 'skills', 'location'];
    this.specs.forEach(function (f) { if (f && f.type === 'text' && ['f_experience', 'f_notice'].indexOf(f.param) === -1) keys.push(f.param); });
    return keys;
  };
  ATS.DTGrid.prototype.highlight = function () {
    if (ATS.highlight) ATS.highlight(this.$el.find('tbody'), ATS.searchTerms(this.state, this.hlKeys()));
  };

  /** DataTables order for a sort key ([] when no column has that key; the server then sorts by it). */
  ATS.DTGrid.prototype.orderFor = function (key, dir) {
    var i, cols = this.opts.columns;
    for (i = 0; i < cols.length; i++) if (cols[i].sort === key) return [[i, dir === 'desc' ? 'desc' : 'asc']];
    return [];
  };

  ATS.DTGrid.prototype.fetch = function (d, callback) {
    var self = this, o = this.opts;
    var p = $.extend({}, this.state, { page: Math.floor(d.start / d.length) + 1, per_page: d.length });
    if (d.order && d.order.length) {
      var col = d.columns[d.order[0].column];
      if (col && col.name) { p.sort = col.name; p.dir = d.order[0].dir; }
    }
    Object.keys(p).forEach(function (k) { if (p[k] === '' || p[k] == null) delete p[k]; });
    this.$panel.addClass('loading');
    // v1.9.17: a newer search replaces an older, slower one (typing in the filters)
    if (this.xhr && this.xhr.abort) this.xhr.abort();
    var my = this.xhr = ATS.get(o.url, p);
    my.done(function (r) {
      if (my !== self.xhr) return;
      self.data = r;
      self.state.page = r.page; self.state.per_page = r.per_page;
      self.state.sort = r.sort || self.state.sort; self.state.dir = r.dir || self.state.dir;
      callback({ draw: d.draw, recordsTotal: r.total_all != null ? r.total_all : r.total, recordsFiltered: r.total, data: r.rows || [] });
      self.$el.find('tr.dt-filters').toggleClass('has-value', self.hasFilters());
      if (o.onLoad) o.onLoad(r, self);
    }).fail(function () {
      if (my !== self.xhr) return; // aborted: the newer request draws the table
      callback({ draw: d.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
    }).always(function () { if (my === self.xhr) self.$panel.removeClass('loading'); });
  };

  ATS.DTGrid.prototype.bindFilters = function () {
    var self = this, timer;
    var apply = function (el) { var p = {}; p[$(el).data('param')] = $(el).val(); self.set(p); };
    this.$el.on('input', 'input[type=search].col-filter', function () { var el = this; clearTimeout(timer); timer = setTimeout(function () { apply(el); }, 300); });
    this.$el.on('change', 'select.col-filter, input[type=date].col-filter', function () { apply(this); });
    this.$el.on('change', 'select.col-range', function () {
      var key = $(this).data('range'), v = this.value, $box = $(this).siblings('.col-dates'), p = {};
      $box.prop('hidden', v !== 'custom');
      if (v === 'custom') { $box.find('input').first().trigger('focus'); return; }
      var from = '';
      if (v !== '') { var d = new Date(); d.setDate(d.getDate() - (+v)); from = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
      $box.find('input').val('');
      p[key + '_from'] = from; p[key + '_to'] = ''; self.set(p);
    });
    this.$el.on('click', '[data-clear-filters]', function () { if (self.opts.onClear) self.opts.onClear(); else self.clearFilters(); });
    // Typing in a filter must not sort the column or submit anything
    this.$el.on('click keydown', '.dt-filter', function (e) { e.stopPropagation(); if (e.type === 'keydown' && e.key === 'Enter') e.preventDefault(); });
  };

  ATS.DTGrid.prototype.hasFilters = function () {
    var s = this.state;
    return this.$el.find('.col-filter').toArray().some(function (el) { return !!s[$(el).data('param')]; });
  };

  /** Clears every column filter (and the toolbar search box handled by the caller). */
  ATS.DTGrid.prototype.clearFilters = function () {
    var p = {};
    this.$el.find('.col-filter').each(function () { $(this).val(''); p[$(this).data('param')] = ''; });
    this.specs.forEach(function (f) { (f && f.hides || []).forEach(function (k) { p[k] = ''; }); });
    this.$el.find('.col-range').val('').siblings('.col-dates').prop('hidden', true);
    return this.set(p);
  };

  /** Same as ATS.DataTable.load(): reload the current page. */
  ATS.DTGrid.prototype.load = function () {
    if (!this.dt) { this.init(); return $.Deferred().resolve().promise(); }
    this.dt.draw(false);
    return $.Deferred().resolve().promise();
  };
  /** Same as ATS.DataTable.set(): new search / filter / sort, back to page 1. */
  ATS.DTGrid.prototype.set = function (params) {
    $.extend(this.state, params, { page: 1 });
    if (!this.dt) { this.init(); return $.Deferred().resolve().promise(); }
    if (params && params.sort) this.dt.order(this.orderFor(params.sort, params.dir));
    this.dt.draw();
    return $.Deferred().resolve().promise();
  };
})(jQuery);

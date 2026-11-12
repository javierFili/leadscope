/* ==========================================================
   VIEW 2 — Business Leads
   ========================================================== */
(function () {
  'use strict';
  const { $, $$, esc, icon, refreshIcons, toast, LeadActions } = window.UI;
  const D = window.AppData;

  const PRESETS = {
    all:       { label: 'All leads',       test: () => true },
    new:       { label: 'New discoveries', test: l => l.status === 'new' },
    pending:   { label: 'Pending analysis',test: l => l.status === 'pending' },
    analyzed:  { label: 'Analyzed',        test: l => ['analyzed', 'report', 'email'].includes(l.status) },
    favorites: { label: 'Favorites',       test: l => l.favorite }
  };

  const FILTERS = [
    { key: 'country', label: 'Country', icon: 'globe', options: () => uniq(D.leads.map(l => l.country)).map(v => [v, v]), get: l => l.country },
    { key: 'city', label: 'City', icon: 'building', options: () => uniq(D.leads.map(l => l.city)).map(v => [v, v]), get: l => l.city },
    { key: 'area', label: 'Area', icon: 'map-pin', options: () => uniq(D.leads.map(l => l.area)).sort().map(v => [v, v]), get: l => l.area },
    { key: 'category', label: 'Business Category', icon: 'utensils', options: () => uniq(D.leads.map(l => l.category)).sort().map(v => [v, v]), get: l => l.category },
    { key: 'status', label: 'Analysis Status', icon: 'scan-search', options: () => Object.entries(D.STATUS).map(([k, v]) => [k, v.label]), get: l => l.status },
    { key: 'opportunity', label: 'Opportunity Level', icon: 'target', options: () => Object.entries(D.OPPORTUNITY).map(([k, v]) => [k, v.label]), get: l => D.opportunityLevel(l) },
    { key: 'contact', label: 'Contact Availability', icon: 'contact', options: () => Object.entries(D.CONTACT_LABEL), get: l => D.contactAvailability(l) },
    { key: 'source', label: 'Data Source', icon: 'database', options: () => D.PROVIDERS.map(p => [p.name, p.name]), get: l => l.sources }
  ];
  function uniq(a) { return [...new Set(a)]; }

  const STATUS_ORDER = { new: 0, pending: 1, analyzed: 2, report: 3, email: 4 };
  const state = {
    q: '', filters: {}, sort: { key: 'opportunityScore', dir: 'desc' },
    page: 1, pageSize: 8, selected: new Set(), showFilters: false, preset: 'all'
  };

  function filtered() {
    const q = state.q.trim().toLowerCase();
    let list = D.leads.filter(PRESETS[state.preset].test);
    if (q) list = list.filter(l => [l.name, l.website, l.address, l.area, l.phone, l.email, l.category].filter(Boolean).join(' ').toLowerCase().includes(q));
    for (const f of FILTERS) {
      const val = state.filters[f.key];
      if (!val) continue;
      list = list.filter(l => { const v = f.get(l); return Array.isArray(v) ? v.includes(val) : v === val; });
    }
    const { key, dir } = state.sort;
    const m = dir === 'asc' ? 1 : -1;
    const val = l => key === 'name' ? l.name : key === 'area' ? l.area : key === 'status' ? STATUS_ORDER[l.status]
      : key === 'lastAnalysis' ? (l.lastAnalysis ? +new Date(l.lastAnalysis) : null) : l[key];
    return list.slice().sort((a, b) => {
      const va = val(a), vb = val(b);
      if (va == null && vb == null) return 0;
      if (va == null) return 1;   // nulls always last
      if (vb == null) return -1;
      return (typeof va === 'string' ? va.localeCompare(vb) : va - vb) * m;
    });
  }

  /* ---------- Row rendering ---------- */
  function contactCell(l) {
    const parts = [];
    parts.push(l.email ? `<span class="contact-dot is-on" data-tooltip="${esc(l.email)}">${icon('mail')}</span>` : `<span class="contact-dot" data-tooltip="No email found">${icon('mail')}</span>`);
    parts.push(l.phone ? `<span class="contact-dot is-on" data-tooltip="${esc(l.phone)}">${icon('phone')}</span>` : `<span class="contact-dot" data-tooltip="No phone">${icon('phone')}</span>`);
    parts.push(l.contactName ? `<span class="contact-dot is-on" data-tooltip="${esc(l.contactName)} · ${esc(l.contactRole)}">${icon('user')}</span>` : `<span class="contact-dot" data-tooltip="No named contact">${icon('user')}</span>`);
    return `<span class="contact-dots">${parts.join('')}</span>`;
  }

  function rowHTML(l) {
    const sel = state.selected.has(l.id);
    return `<tr class="lead-row${sel ? ' is-selected' : ''}" data-id="${l.id}">
      <td class="col-check" data-label=""><input type="checkbox" class="checkbox" data-select="${l.id}" ${sel ? 'checked' : ''} aria-label="Select ${esc(l.name)}"></td>
      <td class="col-company" data-label="Company"><div class="row nowrap">${UI.logo(l)}<div class="lead-name">
        <a class="cell-strong" href="#/lead/${l.id}">${esc(l.name)}</a>${l.favorite ? `<span class="fav-star" data-tooltip="Favorite">${icon('star')}</span>` : ''}
        <div class="cell-sub">${esc(l.category)}</div></div></div></td>
      <td data-label="Location"><div class="nowrap">${esc(l.area)}</div><div class="cell-sub nowrap loc-addr" title="${esc(l.address)}, ${esc(l.city)}">${esc(l.address)}</div></td>
      <td data-label="Website">${l.website ? `<span class="web-cell" title="${esc(l.website)}">${icon('globe')}<span>${esc(l.website.replace(/^www\./, ''))}</span></span>` : `<span class="muted text-xs">No website</span>`}</td>
      <td data-label="Contact">${contactCell(l)}</td>
      <td data-label="Website Score">${UI.scorePill(l.websiteScore)}</td>
      <td data-label="Opportunity">${l.opportunityScore != null ? `<span class="row nowrap"><strong class="opp-val">${l.opportunityScore}</strong>${UI.opportunityBadge(l)}</span>` : UI.opportunityBadge(l)}</td>
      <td data-label="Status">${UI.statusBadge(l.status)}</td>
      <td data-label="Last Analysis" class="nowrap">${l.lastAnalysis ? `<span data-tooltip="${D.fmtDate(l.lastAnalysis, true)}">${D.fmtRelative(l.lastAnalysis)}</span>` : '<span class="muted">Never</span>'}</td>
      <td class="col-actions" data-label="">
        <div class="row nowrap" style="gap:2px;justify-content:flex-end">
          <a class="btn btn--secondary btn--sm" href="#/lead/${l.id}">${icon('eye')}<span class="vd-label">View Details</span></a>
          <div class="dropdown" data-dropdown>
            <button class="icon-btn icon-btn--sm" data-dropdown-toggle aria-label="More actions">${icon('more-horizontal')}</button>
            <div class="dropdown__menu dropdown__menu--right">
              <button class="dropdown__item" data-act="analyze" data-id="${l.id}">${icon('scan-search')}Analyze website</button>
              <button class="dropdown__item" data-act="report" data-id="${l.id}">${icon('file-text')}Generate report</button>
              <button class="dropdown__item" data-act="email" data-id="${l.id}">${icon('mail')}Prepare email</button>
              <div class="dropdown__divider"></div>
              <button class="dropdown__item" data-act="favorite" data-id="${l.id}">${icon('star')}${l.favorite ? 'Remove from favorites' : 'Add to favorites'}</button>
              <a class="dropdown__item" href="#/lead/${l.id}/sources">${icon('history')}Sources & history</a>
            </div></div>
        </div></td></tr>`;
  }

  function thSort(key, label) {
    const active = state.sort.key === key;
    const ic = active ? (state.sort.dir === 'asc' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down';
    return `<th class="is-sortable" data-sort="${key}" aria-sort="${active ? (state.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'}"><span class="th-sort${active ? ' is-sorted' : ''}">${label}${icon(ic)}</span></th>`;
  }

  /* ---------- Render ---------- */
  function render(ctx) {
    const v = ctx.view;
    state.preset = PRESETS[ctx.preset] ? ctx.preset : 'all';
    if (ctx.query.q != null) state.q = ctx.query.q;
    if (ctx.query.opportunity) state.filters = { opportunity: ctx.query.opportunity };
    state.page = 1;

    const counts = Object.fromEntries(Object.entries(PRESETS).map(([k, p]) => [k, D.leads.filter(p.test).length]));

    v.innerHTML = `
      <div class="page-header">
        <div class="page-header__title"><h1>Business Leads</h1><p>Discover, analyze and manage potential business opportunities.</p></div>
        <div class="page-header__actions">
          <button class="btn btn--secondary" id="refreshBtn">${icon('refresh-cw')}Refresh</button>
          ${UI.exportMenu('leads')}
          <button class="btn btn--primary" id="newSearchBtn">${icon('plus')}New Search</button>
        </div>
      </div>

      <div class="card leads-card">
        <div class="tabs leads-tabs">${Object.entries(PRESETS).map(([k, p]) =>
          `<a class="tab${k === state.preset ? ' is-active' : ''}" href="#/leads${k === 'all' ? '' : '/' + k}">${esc(p.label)}<span class="tab__count">${counts[k]}</span></a>`).join('')}</div>

        <div class="leads-toolbar">
          <div class="input-icon leads-search">${icon('search')}<input class="input" id="leadSearch" type="search" placeholder="Search company, website, address or phone..." value="${esc(state.q)}"></div>
          <button class="btn btn--secondary" id="toggleFilters" aria-expanded="${state.showFilters}">${icon('sliders-horizontal')}Filters<span class="filter-count" id="filterCount"></span></button>
          <div class="leads-toolbar__right">
            <span class="text-xs muted" id="resultInfo"></span>
          </div>
        </div>

        <div class="filters-panel${state.showFilters ? ' is-open' : ''}" id="filtersPanel">
          <div class="filters-grid">${FILTERS.map(f => `
            <div class="field"><label class="field__label" for="f-${f.key}">${icon(f.icon)}${f.label}</label>
              <select class="select select--sm" id="f-${f.key}" data-filter="${f.key}"><option value="">Any</option>
                ${f.options().map(([val, lbl]) => `<option value="${esc(val)}"${state.filters[f.key] === val ? ' selected' : ''}>${esc(lbl)}</option>`).join('')}</select></div>`).join('')}
          </div>
          <div class="filters-panel__foot"><button class="btn btn--ghost btn--sm" id="clearFilters">${icon('x')}Clear all filters</button></div>
        </div>
        <div class="active-filters" id="activeFilters"></div>

        <div class="bulk-bar" id="bulkBar">
          <span><strong id="bulkCount">0</strong> selected</span>
          <div class="row row--wrap">
            <button class="btn btn--secondary btn--sm" data-bulk="analyze">${icon('scan-search')}Analyze</button>
            <button class="btn btn--secondary btn--sm" data-bulk="report">${icon('file-text')}Generate reports</button>
            <button class="btn btn--secondary btn--sm" data-bulk="favorite">${icon('star')}Add to favorites</button>
            <button class="btn btn--secondary btn--sm" data-bulk="export">${icon('download')}Export</button>
            <button class="btn btn--ghost btn--sm" data-bulk="clear">Clear</button>
          </div>
        </div>

        <div class="table-wrap">
          <table class="table leads-table">
            <thead><tr>
              <th class="col-check"><input type="checkbox" class="checkbox" id="selectAll" aria-label="Select all on page"></th>
              ${thSort('name', 'Company')}${thSort('area', 'Location')}<th>Website</th><th>Contact</th>
              ${thSort('websiteScore', 'Website Score')}${thSort('opportunityScore', 'Opportunity')}${thSort('status', 'Status')}${thSort('lastAnalysis', 'Last Analysis')}
              <th class="col-actions"><span class="sr-only">Actions</span></th>
            </tr></thead>
            <tbody id="leadsBody">${UI.skeletonRows(6, 10)}</tbody>
          </table>
        </div>

        <div class="pagination" id="pagination"></div>
      </div>`;

    refreshIcons(v);
    const t = setTimeout(draw, 380);

    /* ---- events ---- */
    let debounce;
    $('#leadSearch').addEventListener('input', (e) => { clearTimeout(debounce); debounce = setTimeout(() => { state.q = e.target.value; state.page = 1; draw(); }, 150); });
    $('#toggleFilters').addEventListener('click', () => {
      state.showFilters = !state.showFilters;
      $('#filtersPanel').classList.toggle('is-open', state.showFilters);
      $('#toggleFilters').setAttribute('aria-expanded', state.showFilters);
    });
    $$('[data-filter]', v).forEach(s => s.addEventListener('change', () => {
      state.filters[s.dataset.filter] = s.value || undefined; state.page = 1; draw();
    }));
    $('#clearFilters').addEventListener('click', clearFilters);
    $('#activeFilters').addEventListener('click', (e) => {
      const b = e.target.closest('[data-remove-filter]');
      if (b) { const k = b.dataset.removeFilter; if (k === 'q') { state.q = ''; $('#leadSearch').value = ''; } else { delete state.filters[k]; $(`#f-${k}`).value = ''; } state.page = 1; draw(); }
      if (e.target.closest('#clearAllChips')) clearFilters();
    });
    $('thead', v).addEventListener('click', (e) => {
      const th = e.target.closest('[data-sort]'); if (!th) return;
      const k = th.dataset.sort;
      state.sort = state.sort.key === k ? { key: k, dir: state.sort.dir === 'asc' ? 'desc' : 'asc' } : { key: k, dir: ['name', 'area'].includes(k) ? 'asc' : 'desc' };
      $$('thead [data-sort]', v).forEach(h => h.outerHTML = thSort(h.dataset.sort, h.textContent.trim()));
      refreshIcons($('thead', v));
      draw();
    });
    $('#selectAll').addEventListener('change', (e) => {
      pageItems().forEach(l => e.target.checked ? state.selected.add(l.id) : state.selected.delete(l.id));
      draw();
    });
    $('#leadsBody').addEventListener('change', (e) => {
      const cb = e.target.closest('[data-select]'); if (!cb) return;
      cb.checked ? state.selected.add(cb.dataset.select) : state.selected.delete(cb.dataset.select);
      cb.closest('tr').classList.toggle('is-selected', cb.checked);
      syncSelection();
    });
    $('#leadsBody').addEventListener('click', (e) => {
      const act = e.target.closest('[data-act]');
      if (act) {
        const lead = D.getLead(act.dataset.id);
        const btn = act.closest('tr').querySelector('.btn');
        const a = act.dataset.act;
        if (a === 'favorite') LeadActions.favorite(lead, () => { draw(); Nav.renderSidebar('leads:' + state.preset); refreshIcons($('#sidebarNav')); });
        else if (a === 'email') LeadActions.email(lead);
        else LeadActions[a](lead, btn, draw);
        return;
      }
      if (e.target.closest('a, button, input, .dropdown')) return;
      const row = e.target.closest('tr[data-id]');
      if (row) location.hash = `#/lead/${row.dataset.id}`;
    });
    $('#bulkBar').addEventListener('click', async (e) => {
      const b = e.target.closest('[data-bulk]'); if (!b) return;
      const ids = [...state.selected];
      const list = ids.map(D.getLead);
      switch (b.dataset.bulk) {
        case 'clear': state.selected.clear(); draw(); break;
        case 'favorite': list.forEach(l => l.favorite = true); toast('Added to favorites', `${list.length} companies`); Nav.renderSidebar('leads:' + state.preset); refreshIcons($('#sidebarNav')); draw(); break;
        case 'export': UI.download('leads-selection-demo.csv', UI.leadsToCSV(list), 'text/csv'); toast('Export ready', `${list.length} companies exported to CSV.`); break;
        case 'analyze': {
          const withSite = list.filter(l => l.website);
          const ok = await UI.confirmDialog({ title: `Analyze ${withSite.length} websites?`, text: `${list.length - withSite.length ? (list.length - withSite.length) + ' selected companies have no website and will be skipped. ' : ''}A background job will be queued (simulated).`, confirmLabel: 'Queue analysis', iconName: 'scan-search' });
          if (!ok) return;
          await UI.simulate(b, 900);
          D.jobs.unshift({ id: 'j' + Date.now(), name: `Website analysis · ${withSite.length} selected`, detail: 'Queued from Business Leads', status: 'running', progress: 3, started: 'now', eta: '~4 min' });
          toast('Analysis queued', `${withSite.length} websites added to Background Jobs.`);
          state.selected.clear(); draw(); break;
        }
        case 'report': {
          const ready = list.filter(l => l.websiteScore != null);
          if (!ready.length) { toast('Nothing to generate', 'Selected companies have not been analyzed yet.', 'warning'); return; }
          await UI.simulate(b, 1000);
          ready.forEach(l => { if (l.status === 'analyzed') l.status = 'report'; });
          toast('Reports generated', `${ready.length} reports created${ready.length < list.length ? `, ${list.length - ready.length} skipped (not analyzed)` : ''}.`);
          state.selected.clear(); draw(); break;
        }
      }
    });
    $('#pagination').addEventListener('click', (e) => {
      const p = e.target.closest('[data-page]'); if (!p || p.disabled) return;
      state.page = +p.dataset.page; draw();
      $('.leads-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    $('#pagination').addEventListener('change', (e) => { if (e.target.id === 'pageSize') { state.pageSize = +e.target.value; state.page = 1; draw(); } });
    $('#refreshBtn').addEventListener('click', async (e) => {
      $('#leadsBody').innerHTML = UI.skeletonRows(6, 10);
      await UI.simulate(e.currentTarget, 700);
      draw();
      toast('Leads refreshed', 'Data is up to date (demo).', 'success', 2000);
    });
    $('#newSearchBtn').addEventListener('click', UI.newSearchModal);
    v.querySelector('[data-export="csv"]').addEventListener('click', () => {
      const list = filtered();
      UI.download('business-leads-demo.csv', UI.leadsToCSV(list), 'text/csv');
      toast('Export ready', `${list.length} companies exported (current filters applied).`);
    });

    function clearFilters() {
      state.filters = {}; state.q = ''; $('#leadSearch').value = '';
      $$('[data-filter]', v).forEach(s => s.value = '');
      state.page = 1; draw();
    }

    return {
      crumbs: [{ label: 'Leads', href: '#/leads' }, { label: PRESETS[state.preset].label === 'All leads' ? 'Business Leads' : PRESETS[state.preset].label }],
      cleanup: () => clearTimeout(t)
    };
  }

  function pageItems() {
    const list = filtered();
    const start = (state.page - 1) * state.pageSize;
    return list.slice(start, start + state.pageSize);
  }

  function syncSelection() {
    const n = state.selected.size;
    $('#bulkBar').classList.toggle('is-open', n > 0);
    $('#bulkCount').textContent = n;
    const items = pageItems();
    const onPage = items.filter(l => state.selected.has(l.id)).length;
    const all = $('#selectAll');
    all.checked = items.length > 0 && onPage === items.length;
    all.indeterminate = onPage > 0 && onPage < items.length;
  }

  function draw() {
    const body = $('#leadsBody'); if (!body) return;
    const list = filtered();
    const pages = Math.max(1, Math.ceil(list.length / state.pageSize));
    if (state.page > pages) state.page = pages;
    const items = pageItems();

    body.innerHTML = items.length ? items.map(rowHTML).join('')
      : `<tr><td colspan="10">${UI.emptyState({ icon: 'search-x', title: 'No companies match your criteria', text: 'Try removing some filters or searching with a different term.', action: `<button class="btn btn--secondary" id="emptyClear">${icon('x')}Clear filters</button>` })}</td></tr>`;
    const ec = $('#emptyClear'); if (ec) ec.addEventListener('click', () => $('#clearFilters').click());

    // active filters chips
    const chips = [];
    if (state.q.trim()) chips.push(`<span class="chip">Search: “${esc(state.q.trim())}”<button data-remove-filter="q" aria-label="Remove">${icon('x')}</button></span>`);
    FILTERS.forEach(f => {
      const val = state.filters[f.key]; if (!val) return;
      const lbl = (f.options().find(o => o[0] === val) || [val, val])[1];
      chips.push(`<span class="chip"><span class="muted">${f.label}:</span> ${esc(lbl)}<button data-remove-filter="${f.key}" aria-label="Remove">${icon('x')}</button></span>`);
    });
    $('#activeFilters').innerHTML = chips.length ? chips.join('') + `<button class="btn btn--ghost btn--sm" id="clearAllChips">Clear all</button>` : '';
    $('#activeFilters').classList.toggle('is-visible', chips.length > 0);
    const fc = Object.values(state.filters).filter(Boolean).length;
    $('#filterCount').textContent = fc ? fc : '';
    $('#filterCount').classList.toggle('is-visible', fc > 0);

    const start = list.length ? (state.page - 1) * state.pageSize + 1 : 0;
    const end = Math.min(list.length, state.page * state.pageSize);
    $('#resultInfo').textContent = `${list.length} ${list.length === 1 ? 'company' : 'companies'} · Rome, Italy`;

    $('#pagination').innerHTML = `
      <div class="text-xs muted">Showing <strong>${start}–${end}</strong> of <strong>${list.length}</strong></div>
      <div class="row">
        <label class="text-xs muted row nowrap">Rows <select class="select select--sm" id="pageSize" style="width:68px">${[8, 12, 16].map(n => `<option${n === state.pageSize ? ' selected' : ''}>${n}</option>`).join('')}</select></label>
        <div class="pager">
          <button class="icon-btn icon-btn--sm" data-page="${state.page - 1}" ${state.page <= 1 ? 'disabled' : ''} aria-label="Previous page">${icon('chevron-left')}</button>
          ${Array.from({ length: pages }, (_, i) => `<button class="pager__num${i + 1 === state.page ? ' is-active' : ''}" data-page="${i + 1}">${i + 1}</button>`).join('')}
          <button class="icon-btn icon-btn--sm" data-page="${state.page + 1}" ${state.page >= pages ? 'disabled' : ''} aria-label="Next page">${icon('chevron-right')}</button>
        </div>
      </div>`;

    syncSelection();
    refreshIcons($('.leads-card'));
  }

  Views.leads = render;
})();

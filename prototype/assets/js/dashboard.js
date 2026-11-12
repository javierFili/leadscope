/* ==========================================================
   VIEW 1 — Dashboard
   ========================================================== */
(function () {
  'use strict';
  const { $, $$, esc, icon, refreshIcons, toast, modal, simulate } = window.UI;
  const D = window.AppData;

  const PERIODS = { '7': 'Last 7 days', '30': 'Last 30 days', '90': 'Last 90 days', 'ytd': 'Year to date' };
  const CITIES = { all: 'All cities', rome: 'Rome', milan: 'Milan', naples: 'Naples', florence: 'Florence' };
  const CITY_FACTOR = { all: 1, rome: 0.46, milan: 0.27, naples: 0.15, florence: 0.12 };
  const PERIOD_FACTOR = { '7': 0.28, '30': 1, '90': 2.4, 'ytd': 5.1 };

  const state = { period: '30', city: 'all', chartRange: 30 };
  let lineC = null, donutC = null;
  let jobTimer = null;

  /* ---------- Shared: New Search modal (also used by Leads view) ---------- */
  UI.newSearchModal = function () {
    modal({
      title: 'New lead search', size: 'lg', iconName: 'radar',
      subtitle: 'Configure a discovery job. In the prototype the job is simulated and appears in Background Jobs.',
      body: `<div class="grid grid-2">
        <div class="field"><label class="field__label">Country</label><select class="select" id="nsCountry"><option>Italy</option><option>Spain</option></select></div>
        <div class="field"><label class="field__label">City</label><select class="select" id="nsCity"><option>Rome</option><option>Milan</option><option>Naples</option><option>Florence</option></select></div>
        <div class="field"><label class="field__label">Area (optional)</label><input class="input" id="nsArea" placeholder="e.g. Trastevere, Monti…"></div>
        <div class="field"><label class="field__label">Business category</label><select class="select" id="nsCat"><option>Restaurants</option><option>Pizzerias</option><option>Cafés & Bars</option><option>Wine Bars</option><option>Bakeries</option></select></div>
        <div class="field" style="grid-column:1/-1"><label class="field__label">Data sources</label>
          <div class="row row--wrap" style="gap:14px">${D.PROVIDERS.map((p, i) => `<label class="row text-sm"><input type="checkbox" class="checkbox" ${i < 4 ? 'checked' : ''}> ${esc(p.name)}</label>`).join('')}</div></div>
        <div class="field" style="grid-column:1/-1"><label class="row text-sm"><input type="checkbox" class="checkbox" checked> Automatically queue website analysis for new companies</label></div>
      </div>
      <div class="callout callout--info mt-4">${icon('info')}<div>No real API is called. The search is simulated with demo data.</div></div>`,
      actions: [
        { label: 'Cancel' },
        { label: 'Start search', variant: 'primary', icon: 'play', onClick: async (wrap, btn) => {
          const city = $('#nsCity', wrap).value, cat = $('#nsCat', wrap).value, area = $('#nsArea', wrap).value.trim();
          await simulate(btn, 700);
          D.jobs.unshift({ id: 'j' + Date.now(), name: `${cat} discovery in ${city}${area ? ' · ' + area : ''}`, detail: 'Simulated job · demo data', status: 'running', progress: 4, started: 'now', eta: '~8 min' });
          toast('Search started', `${cat} in ${city} — follow progress in Background Jobs.`);
          if (location.hash.startsWith('#/dashboard')) Nav.route();
        } }
      ]
    });
  };

  UI.exportMenu = function (id, getRows, label) {
    return `<div class="dropdown" data-dropdown>
      <button class="btn btn--secondary" data-dropdown-toggle>${icon('download')}Export${icon('chevron-down')}</button>
      <div class="dropdown__menu dropdown__menu--right">
        <button class="dropdown__item" data-export="csv" data-export-id="${id}">${icon('file-spreadsheet')}Export as CSV</button>
        <button class="dropdown__item" data-demo="PDF export">${icon('file-text')}Export as PDF</button>
        <button class="dropdown__item" data-demo="Google Sheets sync">${icon('sheet')}Send to Google Sheets</button>
      </div></div>`;
  };

  function fmt(n) { return n.toLocaleString('en-US'); }

  function kpiCards(loading) {
    if (loading) return D.kpis.map(() => `<div class="card kpi"><div class="skeleton" style="width:34px;height:34px;border-radius:8px"></div>
      <div class="skeleton skeleton--title" style="width:55%;height:26px;margin-top:14px"></div><div class="skeleton skeleton--text" style="width:70%"></div><div class="skeleton skeleton--text" style="width:85%"></div></div>`).join('');
    const f = CITY_FACTOR[state.city] * PERIOD_FACTOR[state.period];
    return D.kpis.map(k => {
      // Totals (companies, analyzed) are cumulative: scale by city only
      const cumulative = ['companies', 'analyzed', 'reports', 'high'].includes(k.key);
      const value = Math.round(k.value * (cumulative ? CITY_FACTOR[state.city] : f));
      const good = k.invert ? k.delta < 0 : k.delta > 0;
      return `<a class="card kpi" href="${k.href}">
        <div class="kpi__top"><span class="kpi__icon">${icon(k.icon)}</span>
          <span class="kpi__delta ${good ? 'is-good' : 'is-bad'}" data-tooltip="vs. previous period">${icon(k.delta > 0 ? 'trending-up' : 'trending-down')}${k.delta > 0 ? '+' : ''}${k.delta}%</span></div>
        <div class="kpi__value">${fmt(value)}</div>
        <div class="kpi__label">${esc(k.label)}</div>
        <div class="kpi__desc">${esc(k.desc)}</div></a>`;
    }).join('');
  }

  function funnelHTML() {
    const max = D.funnel[0].value;
    const f = CITY_FACTOR[state.city];
    return D.funnel.map((s, i) => {
      const v = Math.round(s.value * f);
      const prev = i ? Math.round(D.funnel[i - 1].value * f) : null;
      const conv = prev ? Math.round((v / prev) * 100) : 100;
      return `<div class="funnel__row" data-tooltip="${esc(s.label)}: ${fmt(v)}${prev ? ` · ${conv}% of previous stage` : ''}">
        <div class="funnel__label"><span>${esc(s.label)}</span><strong>${fmt(v)}</strong></div>
        <div class="funnel__track"><div class="funnel__bar" style="width:${Math.max(3, (s.value / max) * 100)}%;opacity:${1 - i * 0.11}"></div></div>
        <div class="funnel__conv">${i ? `${conv}%` : ''}</div></div>`;
    }).join('');
  }

  function jobsHTML() {
    const meta = {
      running: { badge: 'primary', label: 'Running', icon: 'loader-2', cls: 'is-running' },
      completed: { badge: 'success', label: 'Completed', icon: 'check-circle-2', cls: 'is-completed' },
      failed: { badge: 'danger', label: 'Failed', icon: 'x-circle', cls: 'is-failed' },
      pending: { badge: 'neutral', label: 'Pending', icon: 'clock', cls: 'is-pending' }
    };
    return D.jobs.slice(0, 6).map(j => {
      const m = meta[j.status];
      const barTone = j.status === 'failed' ? 'progress--danger' : j.status === 'completed' ? 'progress--success' : j.status === 'running' ? 'progress--striped' : '';
      const action = j.status === 'failed' ? `<button class="btn btn--secondary btn--sm" data-job-retry="${j.id}">${icon('rotate-ccw')}Retry</button>`
        : j.status === 'running' ? `<button class="icon-btn icon-btn--sm" data-job-cancel="${j.id}" data-tooltip="Cancel job">${icon('square')}</button>`
        : j.status === 'pending' ? `<button class="icon-btn icon-btn--sm" data-job-start="${j.id}" data-tooltip="Start now">${icon('play')}</button>` : '';
      return `<div class="job ${m.cls}" data-job="${j.id}">
        <span class="job__icon">${icon(m.icon)}</span>
        <div class="job__main">
          <div class="row row--between"><span class="job__name">${esc(j.name)}</span>${UI.badge(m.label, m.badge)}</div>
          <div class="job__detail">${esc(j.detail)}</div>
          <div class="row" style="gap:10px;margin-top:8px"><div class="progress ${barTone}" style="flex:1"><div class="progress__bar" style="width:${j.progress}%"></div></div>
            <span class="job__pct">${j.progress}%</span></div>
          <div class="job__meta"><span>Started ${esc(j.started)}</span><span>${esc(j.eta)}</span></div>
        </div>
        <div class="job__action">${action}</div></div>`;
    }).join('');
  }

  function activityHTML() {
    return D.activity.slice(0, 7).map(a => {
      const l = D.getLead(a.leadId);
      return `<tr>
        <td><a class="row nowrap" href="#/lead/${l.id}">${UI.logo(l, 28)}<span><span class="cell-strong">${esc(l.name)}</span><div class="cell-sub">${esc(l.area)}</div></span></a></td>
        <td><span class="row nowrap">${icon(a.icon, 'act-icon')}${esc(a.activity)}</span></td>
        <td>${UI.badge(a.status, a.badge, { dot: true })}</td>
        <td class="nowrap"><span data-tooltip="${D.fmtDate(a.date, true)}">${D.fmtRelative(a.date)}</span></td>
        <td>${UI.userCell(a.by)}</td></tr>`;
    }).join('');
  }

  /* ---------- Charts ---------- */
  function destroyCharts() { if (lineC) lineC.destroy(); if (donutC) donutC.destroy(); lineC = donutC = null; }

  function chartDefaults() {
    if (!window.Chart) return false;
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = '#64748B';
    Chart.defaults.plugins.tooltip.backgroundColor = '#111827';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 6;
    Chart.defaults.plugins.tooltip.titleFont = { weight: '600' };
    Chart.defaults.plugins.tooltip.boxPadding = 4;
    return true;
  }

  function lineChart() {
    const s = D.series(state.chartRange);
    const f = CITY_FACTOR[state.city];
    const fmtLbl = d => state.chartRange <= 7 ? d.toLocaleDateString('en-US', { weekday: 'short', day: 'numeric' }) : d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    const ctx = $('#lineChart');
    const sum = a => a.reduce((x, y) => x + y, 0);
    const disc = s.discovered.map(v => Math.max(1, Math.round(v * f)));
    const anal = s.analyzed.map(v => Math.max(0, Math.round(v * f)));
    $('#lineTotals').innerHTML = `
      <div class="legend-stat"><span class="legend-swatch" style="background:var(--chart-1)"></span><div><small>Leads Discovered</small><strong>${fmt(sum(disc))}</strong></div></div>
      <div class="legend-stat"><span class="legend-swatch" style="background:var(--chart-2)"></span><div><small>Websites Analyzed</small><strong>${fmt(sum(anal))}</strong></div></div>`;
    if (!chartDefaults()) { ctx.parentElement.innerHTML = UI.emptyState({ icon: 'wifi-off', title: 'Chart library unavailable', text: 'Chart.js is loaded from a CDN. Connect to the internet to see charts.' }); return; }
    if (lineC) lineC.destroy();
    lineC = new Chart(ctx, {
      type: 'line',
      data: { labels: s.labels.map(fmtLbl), datasets: [
        { label: 'Leads Discovered', data: disc, borderColor: '#2563EB', backgroundColor: 'rgba(37,99,235,.08)', fill: true, tension: .35, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, pointHoverBorderWidth: 2, pointHoverBackgroundColor: '#fff' },
        { label: 'Websites Analyzed', data: anal, borderColor: '#0D9488', backgroundColor: 'transparent', fill: false, tension: .35, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, pointHoverBorderWidth: 2, pointHoverBackgroundColor: '#fff' }
      ]},
      options: {
        responsive: true, maintainAspectRatio: false, animation: { duration: 500 },
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { usePointStyle: true } },
        scales: {
          x: { grid: { display: false }, border: { color: '#E2E8F0' }, ticks: { maxTicksLimit: state.chartRange <= 7 ? 7 : 8, maxRotation: 0 } },
          y: { beginAtZero: true, grid: { color: '#F1F5F9' }, border: { display: false }, ticks: { maxTicksLimit: 5, precision: 0 } }
        }
      },
      plugins: [{ id: 'crosshair', afterDatasetsDraw(chart) {
        const a = chart.tooltip && chart.tooltip.getActiveElements();
        if (!a || !a.length) return;
        const x = a[0].element.x, { top, bottom } = chart.chartArea, g = chart.ctx;
        g.save(); g.strokeStyle = '#CBD5E1'; g.lineWidth = 1; g.setLineDash([3, 3]);
        g.beginPath(); g.moveTo(x, top); g.lineTo(x, bottom); g.stroke(); g.restore();
      } }]
    });
  }

  function donutChart() {
    const dist = D.opportunityDistribution;
    const f = CITY_FACTOR[state.city];
    const items = [
      { key: 'high', label: 'High', color: '#1E40AF', v: Math.round(dist.high * f) },
      { key: 'medium', label: 'Medium', color: '#3B82F6', v: Math.round(dist.medium * f) },
      { key: 'low', label: 'Low', color: '#93C5FD', v: Math.round(dist.low * f) },
      { key: 'pending', label: 'Pending Analysis', color: '#CBD5E1', v: Math.round(dist.pending * f) }
    ];
    const total = items.reduce((a, b) => a + b.v, 0);
    $('#donutTotal').textContent = fmt(total);
    $('#donutLegend').innerHTML = items.map(i => `<a class="donut-legend__item" href="#/leads?opportunity=${i.key}">
      <span class="legend-swatch" style="background:${i.color}"></span><span class="donut-legend__label">${i.label}</span>
      <span class="donut-legend__value">${fmt(i.v)}</span><span class="donut-legend__pct">${Math.round(i.v / total * 100)}%</span></a>`).join('');
    if (!window.Chart) { $('#donutChart').parentElement.style.display = 'none'; return; }
    if (donutC) donutC.destroy();
    donutC = new Chart($('#donutChart'), {
      type: 'doughnut',
      data: { labels: items.map(i => i.label), datasets: [{ data: items.map(i => i.v), backgroundColor: items.map(i => i.color), borderColor: '#fff', borderWidth: 2, hoverOffset: 4, borderRadius: 3 }] },
      options: { cutout: '72%', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false },
        tooltip: { callbacks: { label: (c) => ` ${c.label}: ${fmt(c.raw)} (${Math.round(c.raw / total * 100)}%)` } } } }
    });
  }

  /* ---------- Render ---------- */
  function render(ctx) {
    const v = ctx.view;
    v.innerHTML = `
      <div class="page-header">
        <div class="page-header__title"><h1>Dashboard</h1><p>Overview of business opportunities and platform activity.</p></div>
        <div class="page-header__actions">
          <div class="select-chip">${icon('calendar')}<select class="select select--sm" id="periodSel" aria-label="Period">${Object.entries(PERIODS).map(([k, l]) => `<option value="${k}"${k === state.period ? ' selected' : ''}>${l}</option>`).join('')}</select></div>
          <div class="select-chip">${icon('map-pin')}<select class="select select--sm" id="citySel" aria-label="City">${Object.entries(CITIES).map(([k, l]) => `<option value="${k}"${k === state.city ? ' selected' : ''}>${l}</option>`).join('')}</select></div>
          ${UI.exportMenu('dashboard')}
          <button class="btn btn--primary" id="newSearchBtn">${icon('plus')}New Search</button>
        </div>
      </div>

      <section class="kpi-grid" id="kpiGrid">${kpiCards(true)}</section>

      <section class="dash-grid dash-grid--charts">
        <div class="card">
          <div class="card__header card__header--plain">
            <div><div class="card__title">Lead Discovery Overview</div><div class="card__subtitle">Daily companies discovered vs. websites analyzed</div></div>
            <div class="segmented" id="rangeSeg">${[7, 30, 90].map(r => `<button data-range="${r}" class="${r === state.chartRange ? 'is-active' : ''}">${r} days</button>`).join('')}</div>
          </div>
          <div class="card__body">
            <div class="line-totals" id="lineTotals"></div>
            <div class="chart-box chart-box--line"><canvas id="lineChart" aria-label="Lead discovery line chart" role="img"></canvas></div>
          </div>
        </div>
        <div class="card">
          <div class="card__header card__header--plain">
            <div><div class="card__title">Opportunity Distribution</div><div class="card__subtitle">All companies by opportunity level</div></div>
            <span class="info-dot" data-tooltip="Opportunity score combines website weaknesses, business reputation and contactability. High ≥ 70.">${icon('info')}</span>
          </div>
          <div class="card__body donut-wrap">
            <div class="chart-box chart-box--donut"><canvas id="donutChart" role="img" aria-label="Opportunity distribution donut chart"></canvas>
              <div class="donut-center"><strong id="donutTotal">—</strong><small>companies</small></div></div>
            <div class="donut-legend" id="donutLegend"></div>
          </div>
        </div>
      </section>

      <section class="dash-grid dash-grid--split">
        <div class="card">
          <div class="card__header card__header--plain">
            <div><div class="card__title">Lead Conversion Funnel</div><div class="card__subtitle">From discovery to approved outreach · conversion vs. previous stage</div></div>
          </div>
          <div class="card__body"><div class="funnel" id="funnel">${funnelHTML()}</div></div>
        </div>
        <div class="card">
          <div class="card__header">
            <div><div class="card__title">Background Jobs</div><div class="card__subtitle">Automated discovery, analysis and enrichment</div></div>
            <span class="badge badge--primary badge--dot" id="runningCount"></span>
          </div>
          <div class="jobs" id="jobs">${jobsHTML()}</div>
        </div>
      </section>

      <section class="card mt-4">
        <div class="card__header">
          <div><div class="card__title">Recent Activity</div><div class="card__subtitle">Latest changes across leads and outreach</div></div>
          <a class="btn btn--ghost btn--sm" href="#/activity">View all${icon('arrow-right')}</a>
        </div>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Company</th><th>Activity</th><th>Status</th><th>Date</th><th>Responsible</th></tr></thead>
          <tbody id="activityBody">${UI.skeletonRows(5, 5)}</tbody></table></div>
      </section>`;

    refreshIcons(v);

    // Simulated load → skeletons then data
    const loadTimer = setTimeout(() => {
      $('#kpiGrid').innerHTML = kpiCards(false);
      $('#activityBody').innerHTML = activityHTML();
      refreshIcons(v);
    }, 450);

    const updateRunning = () => { const n = D.jobs.filter(j => j.status === 'running').length; const el = $('#runningCount'); if (el) el.textContent = `${n} running`; };
    updateRunning();

    lineChart();
    donutChart();

    // Interactions
    $('#rangeSeg').addEventListener('click', (e) => {
      const b = e.target.closest('[data-range]'); if (!b) return;
      state.chartRange = +b.dataset.range;
      $$('#rangeSeg button').forEach(x => x.classList.toggle('is-active', x === b));
      lineChart();
    });
    const refreshAll = (msg) => {
      $('#kpiGrid').innerHTML = kpiCards(true);
      setTimeout(() => {
        $('#kpiGrid').innerHTML = kpiCards(false);
        $('#funnel').innerHTML = funnelHTML();
        destroyCharts(); lineChart(); donutChart();
        refreshIcons(v);
      }, 400);
      toast('Dashboard updated', msg, 'info', 2200);
    };
    $('#periodSel').addEventListener('change', (e) => { state.period = e.target.value; refreshAll(PERIODS[state.period]); });
    $('#citySel').addEventListener('change', (e) => { state.city = e.target.value; refreshAll(CITIES[state.city]); });
    $('#newSearchBtn').addEventListener('click', UI.newSearchModal);
    v.querySelector('[data-export="csv"]').addEventListener('click', () => {
      const rows = [['Metric', 'Value'], ...D.kpis.map(k => [k.label, k.value]), [], ['Funnel stage', 'Value'], ...D.funnel.map(f => [f.label, f.value])];
      UI.download('dashboard-summary-demo.csv', rows.map(r => r.join(',')).join('\n'), 'text/csv');
      toast('Export ready', 'dashboard-summary-demo.csv downloaded.');
    });

    $('#jobs').addEventListener('click', (e) => {
      const r = e.target.closest('[data-job-retry]'), c = e.target.closest('[data-job-cancel]'), s = e.target.closest('[data-job-start]');
      const find = id => D.jobs.find(j => j.id === id);
      if (r) { const j = find(r.dataset.jobRetry); j.status = 'running'; j.progress = 5; j.eta = '~2 min'; j.detail = 'Retrying…'; toast('Job restarted', j.name, 'info'); }
      if (s) { const j = find(s.dataset.jobStart); j.status = 'running'; j.progress = 2; j.started = 'now'; j.eta = '~5 min'; toast('Job started', j.name, 'info'); }
      if (c) {
        const j = find(c.dataset.jobCancel);
        UI.confirmDialog({ title: 'Cancel this job?', text: `“${j.name}” will stop. Already processed items are kept.`, confirmLabel: 'Cancel job', tone: 'danger', iconName: 'square' })
          .then(ok => { if (ok) { j.status = 'failed'; j.detail = 'Cancelled by user'; j.eta = 'Retry available'; drawJobs(); toast('Job cancelled', j.name, 'warning'); } });
        return;
      }
      drawJobs();
    });
    function drawJobs() { const el = $('#jobs'); if (!el) return; el.innerHTML = jobsHTML(); refreshIcons(el); updateRunning(); }

    // Simulate live progress
    jobTimer = setInterval(() => {
      let changed = false;
      D.jobs.forEach(j => {
        if (j.status !== 'running') return;
        j.progress = Math.min(100, j.progress + Math.ceil(Math.random() * 3));
        changed = true;
        if (j.progress >= 100) {
          j.status = 'completed'; j.eta = 'Finished just now';
          toast('Job completed', j.name, 'success');
        }
      });
      if (changed) drawJobs();
    }, 2500);

    return {
      crumbs: [{ label: 'Dashboard' }],
      cleanup: () => { clearTimeout(loadTimer); clearInterval(jobTimer); destroyCharts(); }
    };
  }

  Views.dashboard = render;
})();

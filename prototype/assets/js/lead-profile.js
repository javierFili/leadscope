/* ==========================================================
   VIEW 3 — Lead Profile / Website Analysis
   ========================================================== */
(function () {
  'use strict';
  const { $, $$, esc, icon, refreshIcons, toast, modal, LeadActions } = window.UI;
  const D = window.AppData;

  const TABS = [
    { key: 'overview', label: 'Overview', icon: 'layout-grid' },
    { key: 'analysis', label: 'Website Analysis', icon: 'scan-search' },
    { key: 'findings', label: 'Findings & Opportunities', icon: 'lightbulb' },
    { key: 'business', label: 'Business Information', icon: 'building-2' },
    { key: 'sources', label: 'Sources & History', icon: 'history' }
  ];
  const SEVERITY = { high: { label: 'High', badge: 'danger', icon: 'alert-octagon' }, medium: { label: 'Medium', badge: 'warning', icon: 'alert-triangle' }, low: { label: 'Low', badge: 'info', icon: 'info' } };
  const CHECK = {
    pass: { icon: 'check-circle-2', cls: 'is-pass', label: 'Pass' },
    warn: { icon: 'alert-circle', cls: 'is-warn', label: 'Needs improvement' },
    fail: { icon: 'x-circle', cls: 'is-fail', label: 'Fail' },
    na: { icon: 'minus-circle', cls: 'is-na', label: 'Not available' }
  };
  const RATING = { good: ['Good', 'success'], warn: ['Needs improvement', 'warning'], poor: ['Poor', 'danger'] };

  const reviewed = new Set();

  function addDays(iso, days, h = 0) { const d = new Date(iso); d.setDate(d.getDate() + days); d.setHours(d.getHours() + h); return d.toISOString(); }

  /* ---------- Timeline ---------- */
  function timeline(l) {
    const ev = [{ icon: 'sparkles', title: 'Company discovered', text: `Found via ${l.sources[0]} search “Restaurants in Rome”.`, date: l.discovered, by: 'SYS' }];
    if (l.website) ev.push({ icon: 'globe', title: 'Website detected', text: `${l.website} resolved and reachable (HTTP 200).`, date: addDays(l.discovered, 0, 2), by: 'SYS' });
    if (l.email) ev.push({ icon: 'user-plus', title: 'Contact enriched', text: `Email ${l.email} found via ${l.sources.includes('Hunter') ? 'Hunter' : l.sources[l.sources.length - 1]}${l.contactName ? `; contact ${l.contactName} (${l.contactRole})` : ''}.`, date: addDays(l.discovered, 1), by: 'SYS' });
    if (l.lastAnalysis) ev.push({ icon: 'scan-search', title: 'Analysis completed', text: `Website score ${l.websiteScore}/100 · Opportunity ${l.opportunityScore}/100.`, date: l.lastAnalysis, by: 'LF' });
    if (['report', 'email'].includes(l.status)) ev.push({ icon: 'file-text', title: 'Report generated', text: 'Italian PDF report (6 pages).', date: addDays(l.lastAnalysis, 0, 1), by: l.owner });
    if (l.status === 'email') { const e = D.emails[l.id]; ev.push({ icon: 'mail', title: 'Email drafted', text: `Italian outreach draft — status: ${e ? D.EMAIL_STATUS[e.status].label : 'Draft'}.`, date: e ? e.updated : addDays(l.lastAnalysis, 1), by: e ? e.by : l.owner }); }
    return ev.sort((a, b) => new Date(b.date) - new Date(a.date));
  }

  function timelineHTML(events, compact) {
    return `<ol class="timeline${compact ? ' timeline--compact' : ''}">${events.map(e => `
      <li class="timeline__item"><span class="timeline__dot">${icon(e.icon)}</span>
        <div class="timeline__body"><div class="row row--between row--wrap"><strong>${esc(e.title)}</strong><span class="text-xs muted" data-tooltip="${D.fmtDate(e.date, true)}">${D.fmtRelative(e.date)}</span></div>
        <p>${esc(e.text)}</p>${compact ? '' : `<div class="row text-xs muted" style="margin-top:4px">${UI.userAvatar(e.by)}${esc(D.users[e.by].name)}</div>`}</div></li>`).join('')}</ol>`;
  }

  /* ---------- Header + scores ---------- */
  function headerHTML(l) {
    const updated = l.lastAnalysis || l.discovered;
    return `
      <a class="back-link" href="#/leads">${icon('arrow-left')}Business Leads</a>
      <section class="card profile-head">
        <div class="profile-head__main">
          ${UI.logo(l, 56)}
          <div class="profile-head__info">
            <div class="row row--wrap" style="gap:10px">
              <h1>${esc(l.name)}</h1>
              ${UI.statusBadge(l.status)} ${UI.opportunityBadge(l)} <span class="badge badge--demo" data-tooltip="All data on this page is fictitious">Demo data</span>
            </div>
            <div class="profile-meta">
              <span>${icon('utensils')}${esc(l.category)}</span>
              <span>${icon('map-pin')}${esc(l.address)}, ${esc(l.cap)} ${esc(l.city)} · ${esc(l.area)}</span>
              ${l.website ? `<span>${icon('globe')}<a class="link" href="#" data-demo="External links are disabled in the prototype (${esc(l.website)})">${esc(l.website)}</a></span>` : `<span class="muted">${icon('globe')}No website</span>`}
              <span>${icon('phone')}${esc(l.phone || '—')}</span>
              <span>${icon('mail')}${l.email ? esc(l.email) : '<span class="muted">No email</span>'}</span>
            </div>
            <div class="profile-sources">
              <span class="text-xs muted">Sources:</span>${l.sources.map(s => `<span class="tag">${icon((D.PROVIDERS.find(p => p.name === s) || {}).icon || 'database')}${esc(s)}</span>`).join('')}
              <span class="text-xs muted profile-updated">${icon('refresh-cw')}Updated ${D.fmtRelative(updated)}</span>
            </div>
          </div>
        </div>
        <div class="profile-head__actions">
          <button class="btn btn--primary" id="runAnalysis">${icon('scan-search')}Run Analysis</button>
          <button class="btn btn--secondary" id="genReport">${icon('file-text')}Generate Report</button>
          <button class="btn btn--secondary" id="prepEmail">${icon('mail')}Prepare Email</button>
          <button class="btn btn--secondary" id="editLead">${icon('pencil')}Edit Lead</button>
          <button class="btn btn--secondary btn--icon ${l.favorite ? 'is-fav' : ''}" id="favBtn" data-tooltip="${l.favorite ? 'Remove from favorites' : 'Add to favorites'}" aria-label="Favorite">${icon('star')}</button>
        </div>
      </section>`;
  }

  function scoreCardsHTML(l) {
    if (l.websiteScore == null) {
      return `<section class="score-grid"><div class="card score-card score-card--empty">${UI.emptyState({ icon: 'gauge', title: 'Scores not available yet',
        text: l.website ? 'This company has not been analyzed. Run an analysis to calculate the Website Score and Opportunity Score.' : 'No website on record. Opportunity can be estimated once a website is detected or added.',
        action: l.website ? `<button class="btn btn--primary" data-run-analysis>${icon('scan-search')}Run Analysis</button>` : `<button class="btn btn--secondary" data-edit-lead>${icon('plus')}Add website</button>` })}</div></section>`;
    }
    const a = D.buildAnalysis(l);
    const wTone = UI.scoreTone(l.websiteScore);
    const color = { success: 'var(--success)', warning: 'var(--warning)', danger: 'var(--danger)' };
    const wsBreak = [['Performance', a.perf.score, 25], ...a.groups.map(g => [g.title, g.score, { mobile: 20, seo: 20, security: 10, design: 15, contact: 10 }[g.key]])];
    const oppBreak = [['Website weaknesses', 100 - l.websiteScore, 40], ['Business reputation', Math.round(l.rating * 20), 25], ['Contactability', l.email ? 85 : 40, 20], ['Market density (area)', 70, 15]];
    const bars = (rows) => rows.map(([n, v, w]) => `<div class="breakdown__row"><span>${esc(n)} <small>${w}%</small></span><div class="progress"><div class="progress__bar" style="width:${v}%"></div></div><strong>${v}</strong></div>`).join('');
    return `<section class="score-grid">
      <div class="card score-card">
        <div class="score-card__head">${UI.ring(l.websiteScore, { color: color[wTone] })}
          <div><div class="score-card__eyebrow">${icon('monitor-smartphone')}Website Score</div>
            <div class="score-card__verdict">${l.websiteScore < 40 ? 'Poor website quality' : l.websiteScore < 70 ? 'Below average website quality' : 'Good website quality'}</div>
            <p>Measures the <strong>technical and visual quality</strong> of the current website. <strong>Higher is better.</strong> A low score means the site has clear room for improvement.</p></div></div>
        <div class="breakdown"><div class="breakdown__title">How it is calculated</div>${bars(wsBreak)}</div>
      </div>
      <div class="card score-card">
        <div class="score-card__head">${UI.ring(l.opportunityScore, { color: 'var(--primary)' })}
          <div><div class="score-card__eyebrow">${icon('target')}Opportunity Score</div>
            <div class="score-card__verdict">${D.OPPORTUNITY[D.opportunityLevel(l)].label} commercial opportunity</div>
            <p>Estimates the <strong>commercial potential</strong> of offering web services to this business. <strong>Higher means a stronger opportunity</strong> (weak website + strong, reachable business).</p></div></div>
        <div class="breakdown"><div class="breakdown__title">Contributing factors</div>${bars(oppBreak)}</div>
      </div></section>`;
  }

  /* ---------- Tabs ---------- */
  function overviewTab(l) {
    const findings = D.buildFindings(l);
    const analyzed = l.websiteScore != null;
    const steps = [['Discovered', true], ['Analyzed', analyzed], ['Report', ['report', 'email'].includes(l.status)], ['Email drafted', l.status === 'email'], ['Approved', D.emails[l.id] && D.emails[l.id].status === 'approved'], ['Contacted', false]];
    const current = steps.filter(s => s[1]).length;
    const emailMeta = D.emails[l.id];
    const opps = analyzed ? [
      l.websiteScore < 62 && ['smartphone', 'Mobile-first redesign', 'Rebuild navigation and layout for smartphone visitors.'],
      l.websiteScore < 66 && ['zap', 'Performance optimization', 'Image compression, caching and code cleanup to reduce LCP.'],
      l.websiteScore < 70 && ['search', 'Local SEO package', 'Metadata, structured data and Google Business Profile alignment.'],
      l.websiteScore < 65 && ['calendar-check', 'Online reservation integration', 'Add a booking widget and click-to-call actions.']
    ].filter(Boolean) : [];
    const summary = analyzed
      ? `${esc(l.name)} is a well-reviewed ${esc(l.category.toLowerCase())} in ${esc(l.area)} (${l.rating}★, ${l.reviews.toLocaleString('en-US')} reviews) whose website scores <strong>${l.websiteScore}/100</strong>. ${findings.length ? `The analysis identified <strong>${findings.length} improvement areas</strong>, mainly ${findings.slice(0, 2).map(f => f.title.toLowerCase()).join(' and ')}.` : 'No significant issues were identified.'} Combined with its reputation and ${l.email ? 'verified contact details' : 'limited contact details'}, this results in a <strong>${D.OPPORTUNITY[D.opportunityLevel(l)].label.toLowerCase()} opportunity (${l.opportunityScore}/100)</strong>.`
      : `${esc(l.name)} was discovered ${D.fmtRelative(l.discovered)} and has not been analyzed yet. ${l.website ? 'Run a website analysis to generate an executive summary.' : 'No website is on record, which may itself represent an opportunity for a new web presence.'}`;

    return `<div class="profile-grid">
      <div class="stack">
        <div class="card"><div class="card__header"><div class="card__title">${icon('file-text')}Executive summary</div><span class="badge badge--outline">${icon('cpu')}Auto-generated</span></div>
          <div class="card__body"><p class="summary-text">${summary}</p></div></div>

        <div class="grid grid-2">
          <div class="card"><div class="card__header"><div class="card__title">${icon('alert-triangle')}Main problems</div><a class="link text-xs" href="#/lead/${l.id}/findings" data-tab-link="findings">See all</a></div>
            <div class="card__body card__body--list">${findings.length ? findings.slice(0, 4).map(f => `
              <div class="mini-item"><span class="sev-dot sev-dot--${f.severity}"></span><div><div class="fw-600 text-sm">${esc(f.title)}</div><div class="text-xs muted">${esc(f.category)} · ${SEVERITY[f.severity].label} severity</div></div></div>`).join('')
              : `<p class="muted text-sm">${analyzed ? 'No relevant problems detected.' : 'Available after analysis.'}</p>`}</div></div>
          <div class="card"><div class="card__header"><div class="card__title">${icon('lightbulb')}Opportunities detected</div></div>
            <div class="card__body card__body--list">${opps.length ? opps.map(([ic, t, d]) => `
              <div class="mini-item"><span class="mini-item__icon">${icon(ic)}</span><div><div class="fw-600 text-sm">${t}</div><div class="text-xs muted">${d}</div></div></div>`).join('')
              : `<p class="muted text-sm">${analyzed ? 'Website already performs well; limited service opportunities.' : 'Available after analysis.'}</p>`}</div></div>
        </div>

        <div class="card"><div class="card__header"><div class="card__title">${icon('activity')}Recent activity</div><a class="link text-xs" href="#/lead/${l.id}/sources" data-tab-link="sources">Full history</a></div>
          <div class="card__body">${timelineHTML(timeline(l).slice(0, 4), true)}</div></div>
      </div>

      <div class="stack">
        <div class="card"><div class="card__header"><div class="card__title">${icon('briefcase')}Commercial status</div></div>
          <div class="card__body">
            <ol class="stepper">${steps.map((s, i) => `<li class="stepper__step${i < current ? ' is-done' : ''}${i === current ? ' is-current' : ''}"><span class="stepper__dot">${i < current ? icon('check') : i + 1}</span><span>${s[0]}</span></li>`).join('')}</ol>
            <dl class="kv kv--compact mt-4">
              <dt>Assigned to</dt><dd>${UI.userCell(l.owner)}</dd>
              <dt>Email approval</dt><dd>${emailMeta ? UI.badge(D.EMAIL_STATUS[emailMeta.status].label, D.EMAIL_STATUS[emailMeta.status].badge, { dot: true }) : '<span class="muted">No draft</span>'}</dd>
              <dt>Legal eligibility</dt><dd>${UI.badge('Not assessed', 'neutral', { icon: 'scale' })} <span class="info-dot" data-tooltip="Legal eligibility for commercial communication is tracked separately from approval and from technical email verification.">${icon('info')}</span></dd>
              <dt>Next step</dt><dd>${!analyzed ? 'Run website analysis' : l.status === 'analyzed' ? 'Generate report' : l.status === 'report' ? 'Prepare outreach email' : 'Request review of draft'}</dd>
            </dl>
          </div></div>

        <div class="card"><div class="card__header"><div class="card__title">${icon('info')}General data</div></div>
          <div class="card__body"><dl class="kv kv--compact">
            <dt>Category</dt><dd>${esc(l.category)}</dd>
            <dt>Area</dt><dd>${esc(l.area)}, ${esc(l.city)}</dd>
            <dt>Rating</dt><dd><span class="row">${icon('star', 'star-ic')}<strong>${l.rating}</strong><span class="muted">(${l.reviews.toLocaleString('en-US')} reviews)</span></span></dd>
            <dt>Contact person</dt><dd>${l.contactName ? `${esc(l.contactName)} <span class="muted">· ${esc(l.contactRole)}</span>` : '<span class="muted">Not identified</span>'}</dd>
            <dt>Discovered</dt><dd>${D.fmtDate(l.discovered)}</dd>
            <dt>Last analysis</dt><dd>${D.fmtDate(l.lastAnalysis, true)}</dd>
          </dl></div></div>
      </div>
    </div>`;
  }

  function notAnalyzedHTML(l) {
    return `<div class="card">${UI.emptyState({ icon: 'scan-search', title: 'No analysis available',
      text: l.website ? `Run a website analysis for ${l.website} to see performance, mobile, SEO, security, UX and contactability results.` : 'This company has no website on record, so no analysis can be performed.',
      action: l.website ? `<button class="btn btn--primary" data-run-analysis>${icon('play')}Run Analysis</button>` : '' })}</div>`;
  }

  function metricGauge(m) {
    // place value on a scale where 0..good = green, good..poor = amber, poor..(poor*1.6) = red
    const max = m.poor * 1.6;
    const pos = Math.min(100, (m.value / max) * 100);
    const g = (m.good / max) * 100, p = (m.poor / max) * 100;
    return `<div class="gauge"><div class="gauge__track"><span style="width:${g}%" class="gauge__seg gauge__seg--good"></span><span style="width:${p - g}%" class="gauge__seg gauge__seg--warn"></span><span style="width:${100 - p}%" class="gauge__seg gauge__seg--poor"></span></div>
      <span class="gauge__marker" style="left:${pos}%"></span>
      <div class="gauge__labels"><span style="left:${g}%">${m.good}${m.unit}</span><span style="left:${p}%">${m.poor}${m.unit}</span></div></div>`;
  }

  function analysisTab(l) {
    const a = D.buildAnalysis(l);
    if (!a) return notAnalyzedHTML(l);
    const perfTone = UI.scoreTone(a.perf.score);
    return `
      <div class="analysis-bar">
        <div class="row row--wrap" style="gap:16px">${UI.provenance('verified')}${UI.provenance('auto')}${UI.provenance('na')}</div>
        <div class="row row--wrap text-xs muted">${icon('clock', 'ic-14')}Analyzed ${D.fmtDate(a.analyzedAt, true)} · ${a.pagesCrawled} pages · ${esc(a.engine)}</div>
      </div>

      <div class="card">
        <div class="card__header"><div><div class="card__title">${icon('gauge')}Performance</div><div class="card__subtitle">Core Web Vitals and loading metrics · mobile, simulated 4G</div></div>
          <span class="badge badge--outline">${icon('cpu')}Lab data (simulated)</span></div>
        <div class="card__body perf-wrap">
          <div class="perf-score">${UI.ring(a.perf.score, { color: { success: 'var(--success)', warning: 'var(--warning)', danger: 'var(--danger)' }[perfTone] })}
            <div class="text-sm fw-600" style="margin-top:8px">Performance Score</div>
            <div class="text-xs muted">0–49 poor · 50–89 average · 90+ good</div></div>
          <div class="metrics">${a.perf.metrics.map(m => `
            <div class="metric">
              <div class="row row--between"><span class="metric__key" data-tooltip="${esc(m.name)}">${m.key}</span>${UI.badge(RATING[m.rating][0], RATING[m.rating][1], { dot: true })}</div>
              <div class="metric__value">${m.value}<small>${m.unit || ' score'}</small></div>
              <div class="metric__name">${esc(m.name)}</div>
              ${metricGauge(m)}
              <p class="metric__desc">${esc(m.desc)} <span class="muted">Good ≤ ${m.good}${m.unit}.</span></p>
            </div>`).join('')}</div>
        </div>
      </div>

      <div class="check-grid">${a.groups.map(g => {
        const tone = UI.scoreTone(g.score);
        const counts = { pass: 0, warn: 0, fail: 0, na: 0 }; g.items.forEach(i => counts[i.status]++);
        return `<div class="card check-card">
          <div class="card__header"><div class="card__title">${icon(g.icon)}${g.title}</div>
            <div class="row"><span class="check-score check-score--${tone}">${g.score}</span><span class="text-xs muted">/100</span></div></div>
          <div class="check-card__summary"><div class="progress progress--${tone}"><div class="progress__bar" style="width:${g.score}%"></div></div>
            <div class="row text-xs muted" style="gap:10px;margin-top:6px">${counts.pass ? `<span class="c-pass">${counts.pass} passed</span>` : ''}${counts.warn ? `<span class="c-warn">${counts.warn} to improve</span>` : ''}${counts.fail ? `<span class="c-fail">${counts.fail} failed</span>` : ''}${counts.na ? `<span>${counts.na} n/a</span>` : ''}</div></div>
          <ul class="checks">${g.items.map(i => `<li class="check ${CHECK[i.status].cls}">
            <span class="check__icon" data-tooltip="${CHECK[i.status].label}">${icon(CHECK[i.status].icon)}</span>
            <div class="check__body"><div class="row row--between row--wrap" style="gap:6px"><span class="check__name">${esc(i.name)}</span>${UI.provenance(i.prov)}</div>
              <div class="check__detail">${esc(i.detail)}</div></div></li>`).join('')}</ul>
        </div>`;
      }).join('')}</div>`;
  }

  function findingsTab(l, filter = 'all') {
    if (l.websiteScore == null) return notAnalyzedHTML(l);
    const all = D.buildFindings(l);
    const list = filter === 'all' ? all : all.filter(f => f.severity === filter);
    const count = s => all.filter(f => f.severity === s).length;
    return `
      <div class="callout callout--warning">${icon('flask-conical')}<div><strong>Demonstration data.</strong> Findings below are generated by the prototype from fictitious analysis results. They do not describe a real website.</div></div>
      <div class="row row--between row--wrap mt-4" style="gap:12px">
        <div class="segmented" id="sevFilter">
          <button data-sev="all" class="${filter === 'all' ? 'is-active' : ''}">All (${all.length})</button>
          ${['high', 'medium', 'low'].map(s => `<button data-sev="${s}" class="${filter === s ? 'is-active' : ''}">${SEVERITY[s].label} (${count(s)})</button>`).join('')}
        </div>
        <button class="btn btn--secondary btn--sm" id="findingsToEmail">${icon('mail-plus')}Use findings in email</button>
      </div>
      <div class="findings">${list.length ? list.map(f => {
        const sv = SEVERITY[f.severity];
        const done = reviewed.has(l.id + f.id);
        return `<article class="card finding finding--${f.severity}${done ? ' is-reviewed' : ''}">
          <div class="finding__head">
            <span class="finding__icon">${icon(f.icon)}</span>
            <div class="finding__title"><div class="text-xs muted">${esc(f.category)}</div><h3>${esc(f.title)}</h3></div>
            <div class="row">${UI.badge(sv.label + ' severity', sv.badge, { icon: sv.icon })}</div>
          </div>
          <div class="finding__grid">
            <div><div class="finding__label">Evidence</div><div class="evidence">${icon('file-search')}<span>${esc(f.evidence)}</span></div></div>
            <div><div class="finding__label">Affected URL</div><code class="url">${esc(f.url)}</code></div>
            <div><div class="finding__label">Description</div><p>${esc(f.description)}</p></div>
            <div><div class="finding__label">Recommendation</div><p class="reco">${icon('wand-2')}<span>${esc(f.recommendation)}</span></p></div>
          </div>
          <div class="finding__foot">
            <span class="text-xs muted row">${UI.provenance('auto')}<span>· Demo finding</span></span>
            <button class="btn btn--ghost btn--sm" data-review="${f.id}">${icon(done ? 'check-check' : 'check')}${done ? 'Reviewed' : 'Mark as reviewed'}</button>
          </div>
        </article>`;
      }).join('') : `<div class="card">${UI.emptyState({ icon: 'party-popper', title: 'No findings for this severity', text: 'Try another severity filter.' })}</div>`}</div>`;
  }

  function businessTab(l) {
    const verified = (days) => D.fmtDate(addDays(l.discovered, days));
    const row = (field, value, source, prov, days, optional) => `<tr>
      <td class="fw-600 nowrap">${field}${optional ? ' <span class="badge badge--outline" style="margin-left:4px">Optional</span>' : ''}</td>
      <td>${value || '<span class="muted">Not available</span>'}</td>
      <td class="nowrap">${source ? `<span class="tag">${icon((D.PROVIDERS.find(p => p.name === source) || { icon: 'database' }).icon)}${esc(source)}</span>` : '<span class="muted">—</span>'}</td>
      <td class="nowrap text-sm">${value && days != null ? verified(days) : '<span class="muted">—</span>'}</td>
      <td>${UI.provenance(value ? prov : 'na')}</td></tr>`;
    const src = (pref) => pref.find(p => l.sources.includes(p)) || l.sources[0];
    const social = [l.social.instagram && `Instagram ${esc(l.social.instagram)}`, l.social.facebook && `Facebook ${esc(l.social.facebook)}`].filter(Boolean).join('<br>');
    return `<div class="card">
      <div class="card__header"><div><div class="card__title">${icon('building-2')}Business information</div><div class="card__subtitle">Each field shows its source and verification date</div></div>
        <button class="btn btn--secondary btn--sm" data-edit-lead>${icon('pencil')}Edit</button></div>
      <div class="table-wrap"><table class="table biz-table">
        <thead><tr><th>Field</th><th>Value</th><th>Source</th><th>Verified on</th><th>Status</th></tr></thead>
        <tbody>
          ${row('Trade name', esc(l.name), src(['Google Places', 'OpenStreetMap']), 'verified', 0)}
          ${row('Category', esc(l.category), src(['Google Places', 'TomTom', 'OpenStreetMap']), 'verified', 0)}
          ${row('Address', `${esc(l.address)}, ${esc(l.cap)}`, src(['Google Places', 'OpenStreetMap']), 'verified', 0)}
          ${row('City', esc(l.city), src(['OpenStreetMap', 'Google Places']), 'verified', 0)}
          ${row('Country', esc(l.country), src(['OpenStreetMap', 'Google Places']), 'verified', 0)}
          ${row('Phone', esc(l.phone), src(['Google Places', 'PagineGialle']), 'verified', 1)}
          ${row('Email', l.email ? esc(l.email) : null, src(['Hunter', 'PagineGialle']), 'verified', 1)}
          ${row('Website', l.website ? esc(l.website) : null, src(['Google Places', 'PagineGialle']), 'verified', 0)}
          ${row('Contact person', l.contactName ? `${esc(l.contactName)} · ${esc(l.contactRole)}` : null, src(['Apollo', 'Hunter']), 'auto', 2)}
          ${row('Social media', social || null, 'Google Places', 'auto', 2)}
          ${row('Business hours', esc(l.hours), src(['Google Places']), 'verified', 0)}
          ${row('Fiscal information (P.IVA)', l.vat ? esc(l.vat) : null, l.vat ? src(['PagineGialle']) : null, 'auto', 3, true)}
        </tbody></table></div>
      <div class="card__footer"><span class="text-xs muted">${icon('info', 'ic-14')} Fiscal information is optional and only stored when publicly available.</span></div>
    </div>`;
  }

  function sourcesTab(l) {
    const confidence = { 'Google Places': 96, 'OpenStreetMap': 88, 'TomTom': 84, 'PagineGialle': 79, 'Hunter': 91, 'Apollo': 73 };
    return `<div class="profile-grid profile-grid--sources">
      <div class="card"><div class="card__header"><div><div class="card__title">${icon('database')}Data sources</div><div class="card__subtitle">${l.sources.length} of ${D.PROVIDERS.length} providers returned data</div></div></div>
        <div class="sources-list">${D.PROVIDERS.map((p, i) => {
          const matched = l.sources.includes(p.name);
          const queried = matched || i < 4;
          return `<div class="source ${matched ? 'is-matched' : ''}">
            <span class="source__icon">${icon(p.icon)}</span>
            <div class="source__main"><div class="row row--between row--wrap"><strong>${esc(p.name)}</strong>
              ${matched ? UI.badge('Matched', 'success', { dot: true }) : queried ? UI.badge('No match', 'neutral', { dot: true }) : UI.badge('Not queried', 'outline')}</div>
              <div class="text-xs muted">${esc(p.type)} · ${esc(p.fields)}</div>
              ${matched ? `<div class="row text-xs" style="gap:10px;margin-top:6px"><span class="muted">Confidence</span><div class="progress" style="width:80px"><div class="progress__bar" style="width:${confidence[p.name]}%"></div></div><strong>${confidence[p.name]}%</strong><span class="muted">· synced ${D.fmtRelative(addDays(l.discovered, i % 2))}</span></div>` : ''}
            </div></div>`;
        }).join('')}</div></div>
      <div class="card"><div class="card__header"><div class="card__title">${icon('history')}History</div><span class="text-xs muted">${timeline(l).length} events</span></div>
        <div class="card__body">${timelineHTML(timeline(l))}</div></div>
    </div>`;
  }

  /* ---------- Edit modal ---------- */
  function editLead(l, rerender) {
    const f = (id, label, val, type = 'text') => `<div class="field"><label class="field__label" for="${id}">${label}</label><input class="input" id="${id}" type="${type}" value="${esc(val || '')}"></div>`;
    modal({
      title: 'Edit lead', subtitle: 'Changes are kept in memory for this session only.', size: 'lg', iconName: 'pencil',
      body: `<div class="grid grid-2">${f('eName', 'Trade name', l.name)}${f('eCat', 'Category', l.category)}${f('eAddr', 'Address', l.address)}${f('eArea', 'Area', l.area)}
        ${f('ePhone', 'Phone', l.phone, 'tel')}${f('eEmail', 'Email', l.email, 'email')}${f('eWeb', 'Website', l.website)}${f('eContact', 'Contact person', l.contactName)}</div>`,
      actions: [{ label: 'Cancel' }, { label: 'Save changes', variant: 'primary', icon: 'check', onClick: (w) => {
        const v = id => $('#' + id, w).value.trim();
        if (!v('eName')) { toast('Trade name is required', '', 'error'); return false; }
        const email = v('eEmail');
        if (email && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) { toast('Invalid email address', email, 'error'); return false; }
        Object.assign(l, { name: v('eName'), category: v('eCat'), address: v('eAddr'), area: v('eArea'), phone: v('ePhone') || null, email: email || null, website: v('eWeb') || null, contactName: v('eContact') || null });
        if (l.contactName && !l.contactRole) l.contactRole = 'Contact';
        toast('Lead updated', l.name);
        rerender();
      } }]
    });
  }

  /* ---------- Render ---------- */
  function render(ctx) {
    const v = ctx.view;
    const l = D.getLead(ctx.id);
    if (!l) {
      v.innerHTML = `<div class="card">${UI.emptyState({ icon: 'building', title: 'Company not found', text: 'The lead you are looking for does not exist in the demo dataset.', action: `<a class="btn btn--primary" href="#/leads">Back to Business Leads</a>` })}</div>`;
      return { crumbs: [{ label: 'Leads', href: '#/leads' }, { label: 'Not found' }] };
    }
    let tab = TABS.find(t => t.key === ctx.tab) ? ctx.tab : 'overview';
    let sevFilter = 'all';

    function full() {
      v.innerHTML = `${headerHTML(l)}${scoreCardsHTML(l)}
        <div class="profile-tabs tabs" role="tablist">${TABS.map(t => `<button class="tab${t.key === tab ? ' is-active' : ''}" role="tab" data-tab="${t.key}">${icon(t.icon)}${t.label}${t.key === 'findings' && l.websiteScore != null ? `<span class="tab__count">${D.buildFindings(l).length}</span>` : ''}</button>`).join('')}</div>
        <div class="tab-panel" id="tabPanel"></div>`;
      bindHeader();
      drawTab(false);
      refreshIcons(v);
      UI.animateRings(v);
    }

    function drawTab(loading = true) {
      const panel = $('#tabPanel');
      const content = () => ({ overview: overviewTab, analysis: analysisTab, findings: (x) => findingsTab(x, sevFilter), business: businessTab, sources: sourcesTab }[tab](l));
      if (loading) {
        panel.innerHTML = `<div class="card card__body"><div class="skeleton skeleton--title"></div><div class="skeleton skeleton--text" style="width:90%;margin-top:16px"></div><div class="skeleton skeleton--text" style="width:75%"></div><div class="grid grid-3 mt-4"><div class="skeleton skeleton--block"></div><div class="skeleton skeleton--block"></div><div class="skeleton skeleton--block"></div></div></div>`;
        setTimeout(() => { if (!document.body.contains(panel)) return; panel.innerHTML = content(); refreshIcons(panel); UI.animateRings(panel); }, 220);
      } else { panel.innerHTML = content(); }
    }

    function setTab(t) {
      tab = t;
      $$('.profile-tabs .tab', v).forEach(b => b.classList.toggle('is-active', b.dataset.tab === t));
      history.replaceState(null, '', `#/lead/${l.id}${t === 'overview' ? '' : '/' + t}`);
      const label = TABS.find(x => x.key === t).label;
      Nav.renderBreadcrumbs([{ label: 'Leads', href: '#/leads' }, { label: l.name, href: `#/lead/${l.id}` }, { label }]);
      refreshIcons($('#breadcrumbs'));
      drawTab(true);
    }

    function bindHeader() {
      $('#runAnalysis').addEventListener('click', (e) => LeadActions.analyze(l, e.currentTarget, full));
      $('#genReport').addEventListener('click', (e) => LeadActions.report(l, e.currentTarget, full));
      $('#prepEmail').addEventListener('click', () => LeadActions.email(l));
      $('#editLead').addEventListener('click', () => editLead(l, full));
      $('#favBtn').addEventListener('click', () => LeadActions.favorite(l, () => { full(); Nav.renderSidebar('leads:all'); refreshIcons($('#sidebarNav')); }));
    }

    // Delegated events inside the view
    const onClick = (e) => {
      const t = e.target.closest('[data-tab]'); if (t) { setTab(t.dataset.tab); return; }
      const tl = e.target.closest('[data-tab-link]'); if (tl) { e.preventDefault(); setTab(tl.dataset.tabLink); window.scrollTo({ top: $('.profile-tabs').offsetTop - 70, behavior: 'smooth' }); return; }
      if (e.target.closest('[data-run-analysis]')) { $('#runAnalysis').click(); return; }
      if (e.target.closest('[data-edit-lead]')) { editLead(l, full); return; }
      const sv = e.target.closest('[data-sev]'); if (sv) { sevFilter = sv.dataset.sev; drawTab(false); refreshIcons($('#tabPanel')); return; }
      const rv = e.target.closest('[data-review]');
      if (rv) { const k = l.id + rv.dataset.review; reviewed.has(k) ? reviewed.delete(k) : reviewed.add(k); drawTab(false); refreshIcons($('#tabPanel')); toast(reviewed.has(k) ? 'Finding marked as reviewed' : 'Review removed', '', 'success', 1800); return; }
      if (e.target.closest('#findingsToEmail')) { LeadActions.email(l); }
    };
    v.addEventListener('click', onClick);

    full();
    return {
      crumbs: [{ label: 'Leads', href: '#/leads' }, { label: l.name, href: `#/lead/${l.id}` }, { label: TABS.find(x => x.key === tab).label }],
      cleanup: () => v.removeEventListener('click', onClick)
    };
  }

  Views.leadProfile = render;
})();

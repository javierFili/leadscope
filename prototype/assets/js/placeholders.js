/* ==========================================================
   Secondary views: activity, analysis list, reports, benchmark,
   data sources, settings, outreach lists, 404.
   Lightweight but consistent — they reuse the shared data & UI kit.
   ========================================================== */
(function () {
  'use strict';
  const { esc, icon, toast } = window.UI;
  const D = window.AppData;

  const header = (title, desc, actions = '') => `<div class="page-header"><div class="page-header__title"><h1>${esc(title)}</h1><p>${esc(desc)}</p></div>${actions ? `<div class="page-header__actions">${actions}</div>` : ''}</div>`;
  const comingSoon = (text) => `<div class="callout callout--info mt-4">${icon('construction')}<div><strong>Planned for a later phase.</strong> ${esc(text)}</div></div>`;
  const leadCell = (l) => `<a class="row nowrap" href="#/lead/${l.id}">${UI.logo(l, 28)}<span><span class="cell-strong">${esc(l.name)}</span><div class="cell-sub">${esc(l.category)} · ${esc(l.area)}</div></span></a>`;

  const PAGES = {
    activity(v) {
      v.innerHTML = header('Recent activity', 'Every change across leads, analysis and outreach.') + `
        <div class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Company</th><th>Activity</th><th>Status</th><th>Date</th><th>Responsible</th></tr></thead><tbody>
        ${D.activity.map(a => { const l = D.getLead(a.leadId); return `<tr><td>${leadCell(l)}</td><td><span class="row nowrap">${icon(a.icon, 'act-icon')}${esc(a.activity)}</span></td><td>${UI.badge(a.status, a.badge, { dot: true })}</td><td class="nowrap">${D.fmtDate(a.date, true)}</td><td>${UI.userCell(a.by)}</td></tr>`; }).join('')}
        </tbody></table></div></div>`;
      return [{ label: 'General' }, { label: 'Recent activity' }];
    },

    analysis(v) {
      const list = D.leads.filter(l => l.websiteScore != null).sort((a, b) => a.websiteScore - b.websiteScore);
      const pending = D.leads.filter(l => l.websiteScore == null && l.website);
      v.innerHTML = header('Website Analysis', 'Technical and UX analysis results for every company website.', `<a class="btn btn--secondary" href="#/leads/pending">${icon('clock')}Pending (${pending.length})</a>`) + `
        <div class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Company</th><th>Website</th><th>Website Score</th><th>Performance</th><th>Mobile</th><th>SEO</th><th>Findings</th><th>Analyzed</th><th></th></tr></thead><tbody>
        ${list.map(l => { const a = D.buildAnalysis(l); const g = k => a.groups.find(x => x.key === k).score; return `<tr>
          <td>${leadCell(l)}</td><td class="text-xs muted nowrap">${esc(l.website)}</td><td>${UI.scorePill(l.websiteScore)}</td>
          <td>${UI.scorePill(a.perf.score)}</td><td>${UI.scorePill(g('mobile'))}</td><td>${UI.scorePill(g('seo'))}</td>
          <td>${D.buildFindings(l).length}</td><td class="nowrap">${D.fmtRelative(l.lastAnalysis)}</td>
          <td><a class="btn btn--secondary btn--sm" href="#/lead/${l.id}/analysis">Open</a></td></tr>`; }).join('')}
        </tbody></table></div></div>`;
      return [{ label: 'Análisis' }, { label: 'Website Analysis' }];
    },

    reports(v) {
      const list = D.leads.filter(l => ['report', 'email'].includes(l.status));
      v.innerHTML = header('Informes', 'Generated PDF analysis reports, ready to attach to outreach emails.') + `
        <div class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Report</th><th>Company</th><th>Website Score</th><th>Opportunity</th><th>Language</th><th>Generated</th><th></th></tr></thead><tbody>
        ${list.map(l => `<tr><td><span class="row nowrap">${icon('file-text', 'act-icon')}<span class="text-sm">Analisi_sito_${esc(l.name.replace(/[^\w]+/g, '_'))}.pdf</span></span></td>
          <td>${leadCell(l)}</td><td>${UI.scorePill(l.websiteScore)}</td><td>${UI.opportunityBadge(l)}</td><td>Italian</td><td class="nowrap">${D.fmtDate(l.lastAnalysis)}</td>
          <td class="nowrap"><button class="btn btn--ghost btn--sm" data-demo="PDF download">${icon('download')}PDF</button><a class="btn btn--secondary btn--sm" href="#/composer/${l.id}">${icon('mail')}Email</a></td></tr>`).join('')}
        </tbody></table></div></div>` + comingSoon('Report templates, branding and multi-language export will be designed in the next iteration.');
      return [{ label: 'Análisis' }, { label: 'Informes' }];
    },

    benchmark(v) {
      const rows = [
        ['Google Places', 98, 94, 'Paid · per request', 'Business listings, ratings, hours'],
        ['OpenStreetMap', 81, 86, 'Free', 'Geodata & categories'],
        ['TomTom', 76, 88, 'Paid · tiered', 'POI and addresses'],
        ['PagineGialle', 64, 79, 'Scraping (to validate)', 'Phones and websites'],
        ['Hunter', 58, 91, 'Paid · credits', 'Email discovery & verification'],
        ['Apollo', 37, 73, 'Paid · seats', 'Named contacts & roles']
      ];
      v.innerHTML = header('Provider Benchmark', 'Compare data providers by coverage, accuracy and cost.') + `
        <div class="callout callout--warning">${icon('flask-conical')}<div><strong>Illustrative numbers.</strong> Coverage and accuracy below are placeholders to discuss the layout, not measured results.</div></div>
        <div class="card mt-4"><div class="table-wrap"><table class="table"><thead><tr><th>Provider</th><th>Coverage (Rome sample)</th><th>Field accuracy</th><th>Cost model</th><th>Best for</th></tr></thead><tbody>
        ${rows.map(r => `<tr><td class="cell-strong">${r[0]}</td><td>${UI.scorePill(r[1])}</td><td>${UI.scorePill(r[2])}</td><td class="text-sm">${r[3]}</td><td class="text-sm muted">${r[4]}</td></tr>`).join('')}
        </tbody></table></div></div>` + comingSoon('A benchmark runner that queries each provider on the same sample will be added with the backend.');
      return [{ label: 'Análisis' }, { label: 'Provider Benchmark' }];
    },

    sources(v) {
      v.innerHTML = header('Data Sources', 'Providers used for discovery and enrichment. Connections are simulated.') + `
        <div class="grid grid-3">${D.PROVIDERS.map((p, i) => `<div class="card card__body">
          <div class="row row--between"><span class="row"><span class="kpi__icon">${icon(p.icon)}</span><strong>${esc(p.name)}</strong></span>
            <label class="switch" data-tooltip="Enable / disable (demo)"><input type="checkbox" data-src="${esc(p.name)}" ${i < 5 ? 'checked' : ''}><span></span></label></div>
          <p class="text-sm muted mt-4">${esc(p.type)} — ${esc(p.fields)}.</p>
          <div class="row row--between mt-4"><span class="text-xs muted">${D.leads.filter(l => l.sources.includes(p.name)).length} leads sourced</span>${UI.badge('Not connected · demo', 'neutral')}</div>
        </div>`).join('')}</div>` + comingSoon('API keys, quotas and sync schedules will be configured here once the backend exists.');
      v.addEventListener('change', (e) => { const s = e.target.closest('[data-src]'); if (s) toast(`${s.dataset.src} ${s.checked ? 'enabled' : 'disabled'}`, 'Preference stored for this session only.', 'info', 2200); });
      return [{ label: 'System' }, { label: 'Data Sources' }];
    },

    settings(v) {
      v.innerHTML = header('Settings', 'Workspace, team and outreach preferences.') + `
        <div class="grid grid-2">
          <div class="card"><div class="card__header"><div class="card__title">${icon('user')}Profile</div></div><div class="card__body stack">
            <div class="field"><label class="field__label">Name</label><input class="input" value="${esc(D.currentUser.name)}"></div>
            <div class="field"><label class="field__label">Role</label><input class="input" value="${esc(D.currentUser.role)}" readonly></div>
            <div class="field"><label class="field__label">Email signature</label><textarea class="textarea" rows="3">[Nome responsabile]\n[Nome azienda]\n[Telefono]</textarea></div>
            <button class="btn btn--primary" style="align-self:flex-start" data-demo="Saving settings">${icon('save')}Save</button></div></div>
          <div class="card"><div class="card__header"><div class="card__title">${icon('sliders-horizontal')}Scoring & outreach</div></div><div class="card__body stack">
            <div class="field"><label class="field__label">High opportunity threshold</label><input class="input" type="number" value="70"></div>
            <div class="field"><label class="field__label">Default email language</label><select class="select"><option>Italian</option><option>English</option><option>Spanish</option></select></div>
            <label class="row text-sm"><span class="switch"><input type="checkbox" checked disabled><span></span></span>Require review before any email is marked approved</label>
            <label class="row text-sm"><span class="switch"><input type="checkbox" checked disabled><span></span></span>Track legal eligibility separately from approval</label></div></div>
        </div>` + comingSoon('Team management, roles and permissions will be designed in the next phase.');
      return [{ label: 'System' }, { label: 'Settings' }];
    }
  };

  Views.placeholder = function (ctx) {
    const crumbs = PAGES[ctx.page](ctx.view);
    return { crumbs };
  };

  /* ---------- Outreach lists ---------- */
  Views.emailList = function (ctx) {
    const v = ctx.view;
    const BOX = {
      drafts: { title: 'Email Drafts', desc: 'Outreach drafts being prepared.', filter: 'draft' },
      review: { title: 'Pending Review', desc: 'Drafts waiting for a reviewer’s approval.', filter: 'review' },
      approved: { title: 'Approved', desc: 'Drafts approved by a reviewer. Legal eligibility is tracked separately.', filter: 'approved' },
      history: { title: 'Communication History', desc: 'Emails sent and replies received.' }
    };
    const box = BOX[ctx.box] || BOX.drafts;
    const counts = { draft: 0, review: 0, approved: 0 };
    Object.values(D.emails).forEach(e => counts[e.status]++);
    const tabs = `<div class="tabs" style="padding:0 var(--s-4)">${[['drafts', 'Drafts', counts.draft], ['review', 'Pending Review', counts.review], ['approved', 'Approved', counts.approved], ['history', 'History', 0]]
      .map(([k, l, n]) => `<a class="tab${(ctx.box || 'drafts') === k ? ' is-active' : ''}" href="#/emails/${k}">${l}<span class="tab__count">${n}</span></a>`).join('')}</div>`;

    let body;
    if (ctx.box === 'history') {
      body = UI.emptyState({ icon: 'send', title: 'No emails have been sent', text: 'Sending is disabled in this prototype. Sent emails and replies will appear here once real delivery is implemented and legal eligibility is confirmed.' });
    } else {
      const rows = Object.entries(D.emails).filter(([, e]) => e.status === box.filter);
      body = rows.length ? `<div class="table-wrap"><table class="table"><thead><tr><th>Company</th><th>Subject</th><th>Approval</th><th>Legal eligibility</th><th>Last modified</th><th>Owner</th><th></th></tr></thead><tbody>
        ${rows.map(([id, e]) => { const l = D.getLead(id); const s = D.EMAIL_STATUS[e.status]; return `<tr>
          <td>${leadCell(l)}</td><td class="text-sm">${esc(e.subject || `Possibili miglioramenti per il sito web di ${l.name}`)}</td>
          <td>${UI.badge(s.label, s.badge, { dot: true })}</td><td>${UI.badge('Not assessed', 'neutral', { icon: 'scale' })}</td>
          <td class="nowrap">${D.fmtRelative(e.updated)}</td><td>${UI.userCell(e.by)}</td>
          <td><a class="btn btn--secondary btn--sm" href="#/composer/${id}">${icon('pen-line')}Open</a></td></tr>`; }).join('')}
        </tbody></table></div>`
        : UI.emptyState({ icon: 'inbox', title: `No emails in “${box.title}”`, text: 'Drafts move here as their approval status changes.', action: `<a class="btn btn--secondary" href="#/emails/drafts">View drafts</a>` });
    }
    v.innerHTML = header(box.title, box.desc, `<a class="btn btn--primary" href="#/leads/analyzed">${icon('plus')}New email from lead</a>`) +
      `<div class="card">${tabs}${body}</div>`;
    return { crumbs: [{ label: 'Outreach' }, { label: box.title }] };
  };

  Views.notFound = function (ctx) {
    ctx.view.innerHTML = `<div class="card">${UI.emptyState({ icon: 'map', title: 'Page not found', text: 'This route does not exist in the prototype.', action: `<a class="btn btn--primary" href="#/dashboard">Go to Dashboard</a>` })}</div>`;
    return { crumbs: [{ label: 'Not found' }] };
  };
})();

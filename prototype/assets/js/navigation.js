/* ==========================================================
   Navigation: hash router, sidebar, breadcrumbs, global search
   ========================================================== */
(function () {
  'use strict';
  const { $, $$, esc, icon, refreshIcons } = window.UI;
  const D = window.AppData;

  window.Views = window.Views || {};

  const NAV = [
    { title: 'General', items: [
      { label: 'Dashboard', icon: 'layout-dashboard', href: '#/dashboard', key: 'dashboard' },
      { label: 'Actividad reciente', icon: 'activity', href: '#/activity', key: 'activity' }
    ]},
    { title: 'Leads', items: [
      { label: 'Todos los leads', icon: 'building-2', href: '#/leads', key: 'leads:all', badge: () => D.leads.length },
      { label: 'Nuevos descubrimientos', icon: 'sparkles', href: '#/leads/new', key: 'leads:new', badge: () => D.leads.filter(l => l.status === 'new').length },
      { label: 'Pendientes de análisis', icon: 'clock', href: '#/leads/pending', key: 'leads:pending', badge: () => D.leads.filter(l => l.status === 'pending').length },
      { label: 'Analizados', icon: 'check-circle-2', href: '#/leads/analyzed', key: 'leads:analyzed' },
      { label: 'Favoritos', icon: 'star', href: '#/leads/favorites', key: 'leads:favorites', badge: () => D.leads.filter(l => l.favorite).length }
    ]},
    { title: 'Análisis', items: [
      { label: 'Website Analysis', icon: 'scan-search', href: '#/analysis', key: 'analysis' },
      { label: 'Informes', icon: 'file-bar-chart', href: '#/reports', key: 'reports' },
      { label: 'Provider Benchmark', icon: 'scale', href: '#/benchmark', key: 'benchmark' }
    ]},
    { title: 'Outreach', items: [
      { label: 'Email Drafts', icon: 'file-pen-line', href: '#/emails/drafts', key: 'emails:drafts' },
      { label: 'Pending Review', icon: 'hourglass', href: '#/emails/review', key: 'emails:review', badge: () => Object.values(D.emails).filter(e => e.status === 'review').length },
      { label: 'Approved', icon: 'badge-check', href: '#/emails/approved', key: 'emails:approved' },
      { label: 'Communication History', icon: 'history', href: '#/emails/history', key: 'emails:history' }
    ]},
    { title: 'System', items: [
      { label: 'Data Sources', icon: 'database', href: '#/sources', key: 'sources' },
      { label: 'Settings', icon: 'settings', href: '#/settings', key: 'settings' }
    ]}
  ];

  function renderSidebar(activeKey) {
    $('#sidebarNav').innerHTML = NAV.map(sec => `
      <div class="nav-section">
        <div class="nav-section__title">${esc(sec.title)}</div>
        ${sec.items.map(it => {
          const b = it.badge ? it.badge() : null;
          return `<a class="nav-link${it.key === activeKey ? ' is-active' : ''}" href="${it.href}" data-nav-tip="${esc(it.label)}">
            ${icon(it.icon)}<span class="nav-link__label">${esc(it.label)}</span>${b ? `<span class="nav-link__badge">${b}</span>` : ''}</a>`;
        }).join('')}
      </div>`).join('');
    syncCollapsedTooltips();
  }
  function syncCollapsedTooltips() {
    const collapsed = $('#app').classList.contains('is-collapsed') && window.innerWidth > 1024;
    $$('.nav-link').forEach(a => { if (collapsed) a.dataset.tooltip = a.dataset.navTip; else delete a.dataset.tooltip; });
  }

  function renderBreadcrumbs(crumbs) {
    const sep = icon('chevron-right');
    $('#breadcrumbs').innerHTML = [`<a href="#/dashboard" aria-label="Home">${icon('home')}</a>`]
      .concat(crumbs.map((c, i) => i === crumbs.length - 1
        ? `<span class="is-current">${esc(c.label)}</span>`
        : c.href ? `<a href="${c.href}">${esc(c.label)}</a>` : `<span>${esc(c.label)}</span>`))
      .join(sep);
    document.title = `${crumbs.length ? crumbs[crumbs.length - 1].label + ' · ' : ''}LeadScope`;
  }

  /* ---------- Router ---------- */
  function parseHash() {
    const raw = location.hash.replace(/^#\/?/, '') || 'dashboard';
    const [path, qs] = raw.split('?');
    const parts = path.split('/').filter(Boolean).map(decodeURIComponent);
    const query = Object.fromEntries(new URLSearchParams(qs || ''));
    return { parts, query };
  }

  let cleanup = null;
  function route() {
    const { parts, query } = parseHash();
    const [head, a, b] = parts;
    if (typeof cleanup === 'function') { try { cleanup(); } catch (e) { console.warn(e); } }
    cleanup = null;
    // Fresh element per route: drops any listeners a previous view attached
    const old = $('#view');
    const view = old.cloneNode(false);
    old.replaceWith(view);

    let ctx = { parts, query, view };
    let navKey = head;
    let renderer;

    switch (head) {
      case 'dashboard': renderer = Views.dashboard; break;
      case 'leads': navKey = 'leads:' + (a || 'all'); ctx.preset = a || 'all'; renderer = Views.leads; break;
      case 'lead': navKey = 'leads:all'; ctx.id = a; ctx.tab = b; renderer = Views.leadProfile; break;
      case 'composer': navKey = 'emails:drafts'; ctx.id = a; renderer = Views.composer; break;
      case 'emails': navKey = 'emails:' + (a || 'drafts'); ctx.box = a || 'drafts'; renderer = Views.emailList; break;
      case 'activity': case 'analysis': case 'reports': case 'benchmark': case 'sources': case 'settings':
        renderer = Views.placeholder; ctx.page = head; break;
      default: renderer = Views.notFound;
    }

    renderSidebar(navKey);
    closeDrawer();
    view.classList.add('view-enter');
    try {
      const res = renderer(ctx);
      if (res && res.crumbs) renderBreadcrumbs(res.crumbs);
      cleanup = res && res.cleanup;
    } catch (err) {
      console.error(err);
      view.innerHTML = UI.emptyState({ icon: 'bug', title: 'Something went wrong rendering this view', text: String(err.message || err) });
    }
    refreshIcons(view);
    refreshIcons($('#breadcrumbs'));
    refreshIcons($('#sidebarNav'));
    if (!ctx.keepScroll) window.scrollTo({ top: 0 });
  }

  function go(hash) { if (location.hash === hash) route(); else location.hash = hash; }

  /* ---------- Sidebar collapse / drawer ---------- */
  function setCollapsed(v) {
    $('#app').classList.toggle('is-collapsed', v);
    try { localStorage.setItem('ls.sidebarCollapsed', v ? '1' : '0'); } catch (e) {}
    syncCollapsedTooltips();
    window.dispatchEvent(new Event('resize')); // let charts reflow
  }
  function openDrawer() { $('#app').classList.add('is-drawer-open'); }
  function closeDrawer() { $('#app').classList.remove('is-drawer-open'); }

  /* ---------- Global search ---------- */
  function initGlobalSearch() {
    const input = $('#globalSearch');
    const box = $('#globalSearchResults');
    let idx = -1;
    const render = () => {
      const q = input.value.trim().toLowerCase();
      if (!q) { box.classList.remove('is-open'); return; }
      const hits = D.leads.filter(l => [l.name, l.area, l.category, l.website, l.address].join(' ').toLowerCase().includes(q)).slice(0, 6);
      idx = -1;
      box.innerHTML = hits.length ? hits.map(l => `<a class="gs-item" href="#/lead/${l.id}">${UI.logo(l, 28)}<div><div>${esc(l.name)}</div><small>${esc(l.category)} · ${esc(l.area)}</small></div></a>`).join('')
        + `<a class="gs-item" href="#/leads?q=${encodeURIComponent(input.value.trim())}">${icon('search')}<div>See all results in Business Leads</div></a>`
        : `<div class="gs-empty">No companies match “${esc(input.value)}”.</div>`;
      box.classList.add('is-open');
      refreshIcons(box);
    };
    input.addEventListener('input', render);
    input.addEventListener('focus', render);
    input.addEventListener('keydown', (e) => {
      const items = $$('.gs-item', box);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        idx = (idx + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((it, i) => it.classList.toggle('is-focused', i === idx));
      } else if (e.key === 'Enter') {
        const target = items[idx] || items[items.length - 1];
        if (target) { location.hash = target.getAttribute('href'); input.blur(); box.classList.remove('is-open'); input.value = ''; }
      } else if (e.key === 'Escape') { input.blur(); box.classList.remove('is-open'); }
    });
    document.addEventListener('click', (e) => {
      if (!e.target.closest('.global-search')) box.classList.remove('is-open');
      if (e.target.closest('.gs-item')) { box.classList.remove('is-open'); input.value = ''; }
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) && !document.activeElement.isContentEditable) {
        e.preventDefault(); input.focus();
      }
    });
  }

  /* ---------- Notifications ---------- */
  function renderNotifications() {
    const unread = D.notifications.filter(n => n.unread).length;
    $('#notifBtn').classList.toggle('has-dot', unread > 0);
    const toneBg = { primary: 'var(--primary-soft)', danger: 'var(--danger-soft)', warning: 'var(--warning-soft)', success: 'var(--success-soft)' };
    const toneFg = { primary: 'var(--primary)', danger: 'var(--danger)', warning: 'var(--warning)', success: 'var(--success)' };
    $('#notifMenu').innerHTML = `
      <div class="notif-menu__head"><strong>Notifications ${unread ? `<span class="badge badge--primary">${unread} new</span>` : ''}</strong>
        <button class="btn btn--ghost btn--sm" id="markAllRead" data-close-dd>Mark all as read</button></div>
      ${D.notifications.map((n, i) => `<a class="notif-item${n.unread ? ' is-unread' : ''}" href="${n.href}" data-notif="${i}">
        <span class="notif-item__icon" style="background:${toneBg[n.tone]};color:${toneFg[n.tone]}">${icon(n.icon)}</span>
        <div><div class="notif-item__title">${esc(n.title)}</div><div class="text-sm muted">${esc(n.text)}</div><small>${esc(n.time)}</small></div></a>`).join('')}
      <div class="notif-menu__foot"><a class="link text-sm" href="#/activity">View all activity</a></div>`;
    refreshIcons($('#notifMenu'));
    $('#markAllRead').addEventListener('click', () => {
      D.notifications.forEach(n => n.unread = false);
      renderNotifications();
      UI.toast('All notifications marked as read', '', 'success', 2000);
    });
    $$('[data-notif]').forEach(a => a.addEventListener('click', () => { D.notifications[+a.dataset.notif].unread = false; setTimeout(renderNotifications, 50); }));
  }

  function init() {
    let collapsed = false;
    try { collapsed = localStorage.getItem('ls.sidebarCollapsed') === '1'; } catch (e) {}
    $('#app').classList.toggle('is-collapsed', collapsed);
    $('#sidebarCollapse').addEventListener('click', () => setCollapsed(!$('#app').classList.contains('is-collapsed')));
    $('#menuToggle').addEventListener('click', openDrawer);
    $('#sidebarBackdrop').addEventListener('click', closeDrawer);
    window.addEventListener('resize', syncCollapsedTooltips);
    initGlobalSearch();
    renderNotifications();
    window.addEventListener('hashchange', route);
    if (!location.hash) history.replaceState(null, '', '#/dashboard');
    route();
  }

  window.Nav = { init, go, route, renderSidebar, renderBreadcrumbs, parseHash };
})();

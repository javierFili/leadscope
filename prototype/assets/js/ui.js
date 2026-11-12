/* ==========================================================
   UI kit — shared helpers & components (vanilla JS)
   ========================================================== */
(function () {
  'use strict';
  const D = window.AppData;

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  function esc(str) {
    if (str == null) return '';
    return String(str).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  const icon = (name, cls = '') => `<i data-lucide="${name}"${cls ? ` class="${cls}"` : ''}></i>`;

  function refreshIcons(root) {
    if (window.lucide && window.lucide.createIcons) {
      try { window.lucide.createIcons({ attrs: { 'stroke-width': 1.75 }, root: root || document }); }
      catch (e) { window.lucide.createIcons(); }
    }
  }

  /* ---------- Small render helpers ---------- */
  function badge(text, tone = 'neutral', opts = {}) {
    return `<span class="badge badge--${tone}${opts.dot ? ' badge--dot' : ''}">${opts.icon ? icon(opts.icon) : ''}${esc(text)}</span>`;
  }
  function statusBadge(key) { const s = D.STATUS[key]; return badge(s.label, s.badge, { dot: true }); }
  function opportunityBadge(lead) { const k = D.opportunityLevel(lead); const o = D.OPPORTUNITY[k]; return badge(o.label, o.badge); }
  function scoreTone(score, invert) {
    if (score == null) return 'neutral';
    if (invert) return score >= 70 ? 'danger' : score >= 40 ? 'warning' : 'success';
    return score >= 70 ? 'success' : score >= 40 ? 'warning' : 'danger';
  }
  function scorePill(score, invert) {
    if (score == null) return `<span class="muted text-xs" data-tooltip="Not analyzed yet">—</span>`;
    const tone = scoreTone(score, invert);
    const barTone = invert ? (score >= 70 ? '' : score >= 40 ? '' : '') : tone;
    return `<span class="score-pill"><span class="score-pill__value">${score}</span>
      <span class="progress ${invert ? '' : 'progress--' + barTone}"><span class="progress__bar" style="width:${score}%"></span></span></span>`;
  }
  function logo(lead, size) {
    const st = size ? `width:${size}px;height:${size}px;font-size:${Math.round(size / 2.8)}px;` : '';
    return `<span class="company-logo" style="background:${D.logoColor(lead.id)};${st}">${esc(D.initials(lead.name))}</span>`;
  }
  function userAvatar(id, size = 'xs') {
    const u = D.users[id];
    if (!u) return '';
    if (id === 'SYS') return `<span class="avatar avatar--${size}" style="background:#E2E8F0;color:#475569" data-tooltip="Automated">${icon('bot')}</span>`;
    return `<span class="avatar avatar--${size}" data-tooltip="${esc(u.name)}">${u.id}</span>`;
  }
  function userCell(id) {
    const u = D.users[id];
    return `<span class="row nowrap">${userAvatar(id)}<span class="text-sm">${esc(u ? u.name : '—')}</span></span>`;
  }
  function ring(value, opts = {}) {
    const r = 46, c = 2 * Math.PI * r;
    const color = opts.color || 'var(--primary)';
    return `<div class="ring" style="${opts.size ? `width:${opts.size}px;height:${opts.size}px` : ''}">
      <svg viewBox="0 0 112 112"><circle class="ring__track" cx="56" cy="56" r="${r}" fill="none" stroke-width="9"/>
      <circle class="ring__value" cx="56" cy="56" r="${r}" fill="none" stroke="${color}" stroke-width="9"
        stroke-dasharray="${c}" stroke-dashoffset="${c}" data-ring-target="${c * (1 - value / 100)}"/></svg>
      <div class="ring__label"><div><strong>${value}</strong><small>/ 100</small></div></div></div>`;
  }
  function animateRings(root) {
    requestAnimationFrame(() => requestAnimationFrame(() => {
      $$('[data-ring-target]', root).forEach(el => el.setAttribute('stroke-dashoffset', el.dataset.ringTarget));
    }));
  }
  function provenance(kind) {
    const map = {
      verified: ['badge-check', 'Verified', 'prov--verified', 'Confirmed against a primary source'],
      auto: ['cpu', 'Automated', 'prov--auto', 'Automated evaluation — may require human review'],
      na: ['circle-slash', 'Not available', 'prov--na', 'Data could not be collected']
    };
    const [ic, label, cls, tip] = map[kind] || map.na;
    return `<span class="prov ${cls}" data-tooltip="${tip}">${icon(ic)}${label}</span>`;
  }
  function emptyState({ icon: ic = 'inbox', title, text, action }) {
    return `<div class="empty"><div class="empty__icon">${icon(ic)}</div><h3>${esc(title)}</h3>
      ${text ? `<p>${esc(text)}</p>` : ''}${action || ''}</div>`;
  }
  function skeletonRows(n = 5, cols = 6) {
    return Array.from({ length: n }, () =>
      `<tr>${Array.from({ length: cols }, (_, i) => `<td><div class="skeleton skeleton--text" style="width:${i === 0 ? 70 : 40 + ((i * 17) % 50)}%"></div></td>`).join('')}</tr>`).join('');
  }

  /* ---------- Toasts ---------- */
  const TOAST_ICONS = { success: 'check-circle-2', error: 'x-circle', warning: 'alert-triangle', info: 'info' };
  function toast(title, msg = '', type = 'success', timeout = 3800) {
    const stack = $('#toastStack');
    const el = document.createElement('div');
    el.className = `toast toast--${type}`;
    el.innerHTML = `<span class="toast__icon">${icon(TOAST_ICONS[type])}</span>
      <div class="toast__body"><div class="toast__title">${esc(title)}</div>${msg ? `<div class="toast__msg">${esc(msg)}</div>` : ''}</div>
      <button class="toast__close" aria-label="Dismiss">${icon('x')}</button>`;
    stack.appendChild(el);
    refreshIcons(el);
    const close = () => { el.classList.add('is-leaving'); setTimeout(() => el.remove(), 200); };
    el.querySelector('.toast__close').addEventListener('click', close);
    if (timeout) setTimeout(close, timeout);
    return close;
  }
  const demo = (what) => toast('Demo feature', `${what} is simulated in this prototype.`, 'info');

  /* ---------- Modal ---------- */
  function modal({ title, subtitle, body = '', size = '', actions = [], iconName, tone = 'primary', onOpen }) {
    const root = $('#modalRoot');
    const wrap = document.createElement('div');
    wrap.className = 'modal-backdrop';
    const toneBg = { primary: 'var(--primary-soft)', danger: 'var(--danger-soft)', warning: 'var(--warning-soft)', success: 'var(--success-soft)' }[tone];
    const toneFg = { primary: 'var(--primary)', danger: 'var(--danger)', warning: 'var(--warning)', success: 'var(--success)' }[tone];
    wrap.innerHTML = `<div class="modal ${size ? 'modal--' + size : ''}" role="dialog" aria-modal="true" aria-label="${esc(title)}">
      <div class="modal__header"><div>
        ${iconName ? `<div class="modal__icon" style="background:${toneBg};color:${toneFg}">${icon(iconName)}</div>` : ''}
        <h3>${esc(title)}</h3>${subtitle ? `<p>${subtitle}</p>` : ''}</div>
        <button class="icon-btn icon-btn--sm" data-close aria-label="Close">${icon('x')}</button></div>
      ${body ? `<div class="modal__body">${body}</div>` : ''}
      ${actions.length ? `<div class="modal__footer">${actions.map((a, i) =>
        `<button class="btn btn--${a.variant || 'secondary'}" data-action="${i}">${a.icon ? icon(a.icon) : ''}${esc(a.label)}</button>`).join('')}</div>` : ''}
    </div>`;
    root.appendChild(wrap);
    refreshIcons(wrap);
    const prevFocus = document.activeElement;
    const close = () => {
      wrap.classList.add('is-closing');
      document.removeEventListener('keydown', onKey);
      setTimeout(() => { wrap.remove(); if (prevFocus && prevFocus.focus) prevFocus.focus(); }, 160);
    };
    const onKey = (e) => { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', onKey);
    wrap.addEventListener('mousedown', (e) => { if (e.target === wrap) close(); });
    $$('[data-close]', wrap).forEach(b => b.addEventListener('click', close));
    $$('[data-action]', wrap).forEach(b => b.addEventListener('click', async () => {
      const a = actions[+b.dataset.action];
      if (!a.onClick) return close();
      const res = await a.onClick(wrap, b);
      if (res !== false) close();
    }));
    const firstBtn = $('.modal__footer .btn:last-child', wrap) || $('[data-close]', wrap);
    setTimeout(() => firstBtn && firstBtn.focus(), 50);
    if (onOpen) onOpen(wrap, close);
    return { el: wrap, close };
  }

  function confirmDialog({ title, text, confirmLabel = 'Confirm', tone = 'primary', iconName = 'help-circle' }) {
    return new Promise(resolve => {
      let done = false;
      const m = modal({
        title, subtitle: esc(text), iconName, tone,
        actions: [
          { label: 'Cancel', variant: 'secondary', onClick: () => { done = true; resolve(false); } },
          { label: confirmLabel, variant: tone === 'danger' ? 'danger' : 'primary', onClick: () => { done = true; resolve(true); } }
        ]
      });
      // Resolve false if dismissed via X/backdrop/Escape
      const obs = new MutationObserver(() => { if (!document.body.contains(m.el)) { obs.disconnect(); if (!done) resolve(false); } });
      obs.observe($('#modalRoot'), { childList: true });
    });
  }

  /* Simulated async work with a loading button */
  function simulate(btn, ms = 1100) {
    return new Promise(res => {
      if (btn) { btn.classList.add('is-loading'); btn.disabled = true; }
      setTimeout(() => { if (btn) { btn.classList.remove('is-loading'); btn.disabled = false; } res(); }, ms);
    });
  }

  /* ---------- Dropdowns (delegated) ---------- */
  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-dropdown-toggle]');
    const openDd = $$('.dropdown.is-open');
    if (toggle) {
      const dd = toggle.closest('[data-dropdown]');
      const wasOpen = dd.classList.contains('is-open');
      openDd.forEach(d => d.classList.remove('is-open'));
      if (!wasOpen) {
        dd.classList.add('is-open');
        dd.dataset.openedAt = Date.now();
        // Menus inside scrolling containers (tables) are positioned fixed so they are never clipped
        const menu = dd.querySelector('.dropdown__menu');
        if (menu && dd.closest('.table-wrap')) {
          const r = toggle.getBoundingClientRect();
          menu.style.position = 'fixed';
          menu.style.right = 'auto';
          const mw = menu.offsetWidth, mh = menu.offsetHeight;
          menu.style.left = Math.max(8, Math.min(window.innerWidth - mw - 8, r.right - mw)) + 'px';
          menu.style.top = (r.bottom + mh + 8 > window.innerHeight ? r.top - mh - 6 : r.bottom + 6) + 'px';
        }
      }
      e.stopPropagation();
      return;
    }
    const insideMenu = e.target.closest('.dropdown__menu');
    if (insideMenu && !e.target.closest('.dropdown__item, a, [data-close-dd]')) return;
    openDd.forEach(d => d.classList.remove('is-open'));
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') $$('.dropdown.is-open').forEach(d => d.classList.remove('is-open')); });

  /* ---------- Tooltips (delegated) ---------- */
  const tip = () => $('#tooltip');
  let tipTarget = null;
  document.addEventListener('mouseover', (e) => {
    const t = e.target.closest('[data-tooltip]');
    if (!t || t === tipTarget) return;
    tipTarget = t;
    const el = tip();
    el.textContent = t.dataset.tooltip;
    el.classList.add('is-visible');
    const r = t.getBoundingClientRect();
    const tr = el.getBoundingClientRect();
    let top = r.top - tr.height - 8;
    if (top < 8) top = r.bottom + 8;
    let left = r.left + r.width / 2 - tr.width / 2;
    left = Math.max(8, Math.min(window.innerWidth - tr.width - 8, left));
    el.style.top = top + 'px';
    el.style.left = left + 'px';
  });
  document.addEventListener('mouseout', (e) => {
    if (!tipTarget) return;
    if (e.relatedTarget && tipTarget.contains(e.relatedTarget)) return;
    tipTarget = null;
    tip().classList.remove('is-visible');
  });
  window.addEventListener('scroll', (e) => {
    tipTarget = null; tip().classList.remove('is-visible');
    // fixed-position menus would detach from their trigger on scroll → close them
    $$('.table-wrap .dropdown.is-open').forEach(d => {
      if (Date.now() - (+d.dataset.openedAt || 0) < 400) return;
      if (!e.target.closest || !e.target.closest('.dropdown__menu')) d.classList.remove('is-open');
    });
  }, true);

  /* ---------- Demo-only buttons ---------- */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-demo]');
    if (b) { e.preventDefault(); toast('Demo feature', b.dataset.demo, 'info'); }
  });

  /* ---------- Download helper ---------- */
  function download(filename, content, type = 'text/plain') {
    const blob = new Blob([content], { type });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 200);
  }

  function leadsToCSV(list) {
    const cols = ['name', 'category', 'address', 'area', 'city', 'website', 'email', 'phone', 'websiteScore', 'opportunityScore', 'status', 'lastAnalysis'];
    const q = v => `"${String(v == null ? '' : v).replace(/"/g, '""')}"`;
    return [cols.join(','), ...list.map(l => cols.map(c => q(l[c])).join(','))].join('\n');
  }

  /* Shared lead actions so every view behaves the same */
  const LeadActions = {
    async analyze(lead, btn, onDone) {
      if (!lead.website) { toast('No website to analyze', `${lead.name} has no website on record.`, 'warning'); return; }
      const ok = await confirmDialog({ title: `Run analysis for ${lead.name}?`, text: `A simulated scan of ${lead.website} will run (performance, mobile, SEO, security, UX, contactability).`, confirmLabel: 'Run analysis', iconName: 'scan-search' });
      if (!ok) return;
      await simulate(btn, 1600);
      if (lead.websiteScore == null) {
        // deterministic pseudo-score from name
        let h = 0; for (const c of lead.id) h = (h * 17 + c.charCodeAt(0)) % 997;
        lead.websiteScore = 30 + (h % 45);
        lead.opportunityScore = Math.min(95, 110 - lead.websiteScore - (h % 9));
      }
      lead.lastAnalysis = new Date(D.TODAY).toISOString();
      if (lead.status === 'new' || lead.status === 'pending') lead.status = 'analyzed';
      D.activity.unshift({ leadId: lead.id, activity: 'Website analysis completed', icon: 'scan-search', status: 'Completed', badge: 'success', date: lead.lastAnalysis, by: D.currentUser.id });
      toast('Analysis completed', `${lead.name}: website score ${lead.websiteScore}/100 (simulated).`);
      onDone && onDone();
    },
    async report(lead, btn, onDone) {
      if (lead.websiteScore == null) { toast('Analysis required', 'Run a website analysis before generating a report.', 'warning'); return; }
      await simulate(btn, 1300);
      if (['analyzed', 'new', 'pending'].includes(lead.status)) lead.status = 'report';
      D.activity.unshift({ leadId: lead.id, activity: 'Report generated', icon: 'file-text', status: 'Ready', badge: 'info', date: new Date(D.TODAY).toISOString(), by: D.currentUser.id });
      modal({
        title: 'Report generated', iconName: 'file-check-2', tone: 'success',
        subtitle: `Website analysis report for <strong>${esc(lead.name)}</strong> is ready (demo).`,
        body: `<div class="callout">${icon('file-text')}<div><strong>Analisi_${esc(lead.name.replace(/\s+/g, '_'))}.pdf</strong><br>6 pages · Italian · Website score ${lead.websiteScore}/100 · Opportunity ${lead.opportunityScore}/100</div></div>`,
        actions: [
          { label: 'Close' },
          { label: 'Prepare Email', variant: 'primary', icon: 'mail', onClick: () => { location.hash = `#/composer/${lead.id}`; } }
        ]
      });
      onDone && onDone();
    },
    email(lead) {
      if (!lead.email) { toast('No email on record', `${lead.name} has no verified email. Enrich contact data first.`, 'warning'); return; }
      location.hash = `#/composer/${lead.id}`;
    },
    favorite(lead, onDone) {
      lead.favorite = !lead.favorite;
      toast(lead.favorite ? 'Added to favorites' : 'Removed from favorites', lead.name, lead.favorite ? 'success' : 'info', 2200);
      onDone && onDone();
    }
  };

  window.UI = {
    $, $$, esc, icon, refreshIcons, badge, statusBadge, opportunityBadge, scorePill, scoreTone, logo, userAvatar, userCell,
    ring, animateRings, provenance, emptyState, skeletonRows, toast, demo, modal, confirmDialog, simulate, download, leadsToCSV, LeadActions
  };
})();

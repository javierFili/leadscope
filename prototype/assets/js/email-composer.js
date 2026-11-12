/* ==========================================================
   VIEW 4 — Email Composer
   ========================================================== */
(function () {
  'use strict';
  const { $, $$, esc, icon, refreshIcons, toast, modal, confirmDialog, simulate } = window.UI;
  const D = window.AppData;

  const SENDER = { name: 'Giulia Bianchi', email: 'giulia.bianchi@company.example', company: 'Your Company S.r.l. (demo)' };
  const STORE_KEY = 'ls.drafts.v1';

  /* ---------- Templates (Italian) ---------- */
  const SIGNATURE = `<p>Cordiali saluti,</p><p>[Nome responsabile]<br>[Nome azienda]<br>[Telefono]<br>[Website]</p>`;

  function original(l) {
    return `<p>Gentile Team di ${esc(l.name)},</p>
<p>abbiamo avuto modo di consultare il vostro sito web e abbiamo individuato alcuni aspetti che potrebbero essere migliorati per rendere più efficace la vostra presenza online.</p>
<p>In particolare, abbiamo osservato:</p>
<ul><li>Alcune criticità nell'esperienza di navigazione da dispositivi mobili.</li><li>Possibili miglioramenti nelle prestazioni di caricamento delle pagine.</li><li>Opportunità per rendere più immediatamente accessibili le informazioni relative al ristorante e ai contatti.</li></ul>
<p>Riteniamo che piccoli interventi mirati potrebbero contribuire a migliorare l'esperienza dei vostri visitatori e la presentazione dei vostri servizi online.</p>
<p>Abbiamo preparato una breve analisi con alcune osservazioni e possibili interventi.</p>
<p>Se l'argomento è di vostro interesse e siete disponibili a ricevere ulteriori informazioni, saremo lieti di approfondire.</p>
${SIGNATURE}`;
  }
  function greeting(l) { return l.contactName ? `Gentile ${esc(l.contactName.split(' ')[0])},` : `Gentile Team di ${esc(l.name)},`; }

  const VARIANTS = {
    regenerate: (l, n) => [
      `<p>${greeting(l)}</p>
<p>navigando sul sito di <strong>${esc(l.name)}</strong> abbiamo notato alcuni elementi che, con interventi contenuti, potrebbero rendere la vostra presenza online ancora più efficace.</p>
<p>Le aree principali che abbiamo individuato sono:</p>
<ul><li>la navigazione da smartphone, oggi poco immediata;</li><li>i tempi di caricamento delle pagine principali;</li><li>la visibilità di contatti, orari e prenotazioni.</li></ul>
<p>Abbiamo raccolto queste osservazioni in una breve analisi che vi alleghiamo. Saremo felici di illustrarvela in una breve chiamata, senza alcun impegno.</p>
${SIGNATURE}`,
      `<p>${greeting(l)}</p>
<p>vi scriviamo perché abbiamo analizzato il sito web di ${esc(l.name)} e crediamo che ci siano margini concreti per migliorarne l'efficacia, soprattutto per chi vi cerca da mobile.</p>
<p>In sintesi: navigazione mobile migliorabile, pagine lente da caricare e informazioni di contatto poco in evidenza.</p>
<p>Nel documento allegato trovate i dettagli e alcune proposte di intervento. Se lo ritenete utile, possiamo approfondire insieme.</p>
${SIGNATURE}`][n % 2],
    professional: (l) => `<p>${greeting(l)}</p>
<p>ci permettiamo di contattarvi in seguito a un'analisi del sito web di <strong>${esc(l.name)}</strong>, dalla quale sono emersi alcuni ambiti di miglioramento che riteniamo possano incidere positivamente sulla vostra presenza digitale.</p>
<p>Nello specifico, segnaliamo:</p>
<ul><li>un'esperienza di navigazione da dispositivi mobili non pienamente ottimizzata;</li><li>tempi di caricamento superiori ai valori di riferimento raccomandati;</li><li>una visibilità limitata delle informazioni di contatto e prenotazione.</li></ul>
<p>Abbiamo predisposto un documento di sintesi con le osservazioni rilevate e le relative proposte di intervento, che restiamo a disposizione di illustrarvi nei tempi e nei modi a voi più congeniali.</p>
<p>Ringraziandovi per l'attenzione, porgiamo distinti saluti.</p>
<p>[Nome responsabile]<br>[Nome azienda]<br>[Telefono]<br>[Website]</p>`,
    shorter: (l) => `<p>${greeting(l)}</p>
<p>abbiamo analizzato il sito di ${esc(l.name)} e individuato tre aree di miglioramento: <strong>navigazione mobile</strong>, <strong>velocità di caricamento</strong> e <strong>visibilità dei contatti</strong>.</p>
<p>Vi alleghiamo una breve analisi. Se vi interessa, possiamo approfondire in 15 minuti.</p>
${SIGNATURE}`,
    findings: (l) => {
      const f = D.buildFindings(l);
      const a = D.buildAnalysis(l);
      const lcp = a ? a.perf.metrics[0] : null;
      const items = f.length ? f.slice(0, 4).map(x => {
        if (x.id === 'f2' && lcp) return `<li><strong>Velocità di caricamento:</strong> la pagina principale impiega circa ${String(lcp.value).replace('.', ',')} secondi per mostrare il contenuto principale (il valore consigliato è inferiore a 2,5 s).</li>`;
        if (x.id === 'f1') return `<li><strong>Navigazione mobile:</strong> su smartphone il menu risulta parzialmente coperto e diversi pulsanti sono difficili da toccare.</li>`;
        if (x.id === 'f3') return `<li><strong>Visibilità su Google:</strong> diverse pagine non hanno una descrizione dedicata, riducendo l'efficacia nei risultati di ricerca locali.</li>`;
        if (x.id === 'f4') return `<li><strong>Contatti:</strong> telefono e indirizzo compaiono solo a fondo pagina, senza pulsante di chiamata diretta.</li>`;
        return `<li><strong>Dati strutturati:</strong> mancano le informazioni che permettono a Google di mostrare orari e menu direttamente nei risultati.</li>`;
      }).join('') : '<li>Il sito presenta buone prestazioni generali; alcuni dettagli potrebbero comunque essere ottimizzati.</li>';
      return `<p>${greeting(l)}</p>
<p>abbiamo analizzato il sito web di <strong>${esc(l.name)}</strong> (${esc(l.website || '')}) e, considerando l'ottima reputazione del locale${l.rating ? ` (${String(l.rating).replace('.', ',')}★ su ${l.reviews.toLocaleString('it-IT')} recensioni)` : ''}, crediamo che il sito possa rappresentarvi ancora meglio.</p>
<p>Ecco cosa abbiamo rilevato:</p>
<ul>${items}</ul>
<p>Trovate i dettagli tecnici e le possibili soluzioni nell'analisi allegata. Se l'argomento è di vostro interesse, saremo lieti di approfondire.</p>
${SIGNATURE}`;
    },
    approach: {
      consultative: (l) => `<p>${greeting(l)}</p>
<p>ci occupiamo di aiutare ristoranti del quartiere ${esc(l.area)} a trasformare il proprio sito in uno strumento utile per i clienti. Analizzando il sito di ${esc(l.name)} ci siamo chiesti: <em>quanto è semplice, oggi, prenotare un tavolo da smartphone?</em></p>
<p>Dalla nostra analisi emergono alcuni punti su cui potrebbe valere la pena riflettere insieme:</p>
<ul><li>il percorso per arrivare al menu e ai contatti da mobile;</li><li>la velocità con cui si caricano le pagine;</li><li>la presenza di un sistema di prenotazione online.</li></ul>
<p>Vi andrebbe di confrontarci su questi aspetti? Saremmo felici di ascoltare anche le vostre esigenze.</p>
${SIGNATURE}`,
      value: (l) => `<p>${greeting(l)}</p>
<p>la maggior parte dei clienti che cerca un ristorante a ${esc(l.area)} lo fa da smartphone. Un sito rapido e chiaro può tradursi direttamente in più chiamate e più prenotazioni.</p>
<p>Per ${esc(l.name)} abbiamo individuato tre interventi con un buon rapporto tra impegno e risultato:</p>
<ul><li>ottimizzazione della navigazione mobile;</li><li>riduzione dei tempi di caricamento;</li><li>pulsanti di chiamata e prenotazione sempre visibili.</li></ul>
<p>Nell'analisi allegata trovate una stima dei tempi e delle priorità.</p>
${SIGNATURE}`,
      direct: (l) => `<p>${greeting(l)}</p>
<p>siamo un'agenzia web di Roma. Abbiamo analizzato il sito di ${esc(l.name)}: è migliorabile su mobile, velocità e visibilità dei contatti.</p>
<p>Possiamo inviarvi una proposta con costi e tempi?</p>
${SIGNATURE}`
    }
  };

  /* ---------- Draft persistence ---------- */
  function loadStore() { try { return JSON.parse(localStorage.getItem(STORE_KEY) || '{}'); } catch (e) { return {}; } }
  function saveStore(s) { try { localStorage.setItem(STORE_KEY, JSON.stringify(s)); return true; } catch (e) { return false; } }

  function sanitize(html) {
    const t = document.createElement('template');
    t.innerHTML = html;
    t.content.querySelectorAll('script,style,iframe,object,embed,link,meta').forEach(n => n.remove());
    t.content.querySelectorAll('*').forEach(n => {
      [...n.attributes].forEach(a => {
        if (/^on/i.test(a.name)) n.removeAttribute(a.name);
        if (a.name === 'href' && /^\s*javascript:/i.test(a.value)) n.removeAttribute('href');
        if (!['href', 'target', 'rel'].includes(a.name)) n.removeAttribute(a.name);
      });
    });
    return t.innerHTML;
  }
  function highlightPlaceholders(html) {
    // only in text nodes, not inside tags/attrs
    return html.replace(/>([^<]*)</g, (m, txt) => '>' + txt.replace(/\[([^\]<>]{2,40})\]/g, '<mark class="ph" title="Placeholder to fill">[$1]</mark>') + '<');
  }

  /* ---------- Render ---------- */
  function render(ctx) {
    const v = ctx.view;
    const l = D.getLead(ctx.id || 'da-mario');
    if (!l) {
      v.innerHTML = `<div class="card">${UI.emptyState({ icon: 'mail-x', title: 'Lead not found', text: 'Choose a company from Business Leads to prepare an email.', action: `<a class="btn btn--primary" href="#/leads">Go to Business Leads</a>` })}</div>`;
      return { crumbs: [{ label: 'Outreach', href: '#/emails/drafts' }, { label: 'Email Composer' }] };
    }
    if (!D.emails[l.id]) D.emails[l.id] = { status: 'draft', updated: new Date(D.TODAY).toISOString(), by: D.currentUser.id, lang: 'Italian' };
    const meta = D.emails[l.id];
    const stored = loadStore()[l.id];
    const st = {
      subject: (stored && stored.subject) || meta.subject || `Possibili miglioramenti per il sito web di ${l.name}`,
      html: (stored && stored.html) || meta.html || original(l),
      to: (stored && stored.to) || l.email || '',
      contact: (stored && stored.contact) || l.contactName || '',
      dirty: false, variant: 0, previewMode: 'desktop', mobileTab: 'editor', attach: true,
      aiOpen: window.innerWidth > 1500, history: []
    };
    if (stored && stored.savedAt) meta.updated = stored.savedAt;
    const verified = !!l.email;
    const fileName = `Analisi_sito_${l.name.replace(/[^\w]+/g, '_')}.pdf`;

    v.innerHTML = `
      <div class="page-header composer-header">
        <div class="page-header__title">
          <h1>Email Composer</h1>
          <div class="composer-meta">
            <a class="meta-item link-muted" href="#/lead/${l.id}">${UI.logo(l, 20)}${esc(l.name)}</a>
            <span class="meta-item" id="approvalBadge">${UI.badge(D.EMAIL_STATUS[meta.status].label, D.EMAIL_STATUS[meta.status].badge, { dot: true })}</span>
            <span class="meta-item">${icon('languages')}Italian</span>
            <span class="meta-item" id="lastModified">${icon('clock')}Modified ${D.fmtRelative(meta.updated)}</span>
            <span class="meta-item">${UI.userAvatar(meta.by)}${esc(D.users[meta.by].name)}</span>
          </div>
        </div>
        <div class="page-header__actions">
          <span class="save-state" id="saveState">${icon('check-circle-2')}All changes saved</span>
          <button class="btn btn--secondary" id="aiToggle" aria-pressed="${st.aiOpen}">${icon('sparkles')}AI Assistant</button>
        </div>
      </div>

      <div class="callout callout--warning composer-demo-note">${icon('flask-conical')}
        <div><strong>Demo content.</strong> Este es contenido ficticio de demostración, no una comunicación autorizada para enviar. Sending is disabled in this prototype.</div></div>

      <div class="composer-tabs segmented" id="composerTabs">
        <button data-mtab="editor" class="is-active">${icon('pen-line')}Editor</button>
        <button data-mtab="preview">${icon('eye')}Preview</button>
        <button data-mtab="ai">${icon('sparkles')}AI</button>
      </div>

      <div class="composer ${st.aiOpen ? 'has-ai' : ''}" id="composer" data-mtab="editor">
        <!-- EDITOR -->
        <section class="composer__col composer__editor">
          <div class="card">
            <div class="card__header"><div class="card__title">${icon('user-round')}Recipient Information</div>
              ${verified ? UI.badge('Email verified', 'success', { icon: 'badge-check' }) : UI.badge('No verified email', 'warning', { icon: 'alert-triangle' })}</div>
            <div class="card__body recipient-grid">
              <div class="field"><label class="field__label" for="toInput">To</label><input class="input" id="toInput" type="email" value="${esc(st.to)}" placeholder="name@company.example"></div>
              <div class="field"><label class="field__label" for="contactInput">Contact Name</label><input class="input" id="contactInput" value="${esc(st.contact)}" placeholder="Not identified"></div>
              <div class="field"><label class="field__label">Company</label><input class="input" value="${esc(l.name)}" readonly></div>
              <div class="field"><label class="field__label">Email Source</label><div class="static-field">${verified ? `${icon('at-sign')}${l.sources.includes('Hunter') ? 'Hunter · website contact page' : 'PagineGialle listing'}` : '<span class="muted">—</span>'}</div></div>
              <div class="field"><label class="field__label">Verification Status <span class="info-dot" data-tooltip="Technical check only (syntax, domain, mailbox). It does not prove consent or legal authorization.">${icon('info')}</span></label>
                <div class="static-field">${verified ? `${UI.badge('Deliverable', 'success', { dot: true })}<span class="text-xs muted">SMTP check passed (simulated)</span>` : UI.badge('Unverified', 'neutral', { dot: true })}</div></div>
              <div class="field"><label class="field__label">Last Verified</label><div class="static-field">${verified ? D.fmtDate(l.lastAnalysis || l.discovered, true) : '—'}</div></div>
            </div>
          </div>

          <div class="card editor-card">
            <div class="subject-row"><label for="subjectInput">Subject</label><input id="subjectInput" class="subject-input" value="${esc(st.subject)}" maxlength="140"><span class="text-xs muted" id="subjectCount"></span></div>
            <div class="toolbar" role="toolbar" aria-label="Formatting">
              <button class="tb-btn" data-cmd="bold" data-tooltip="Bold (Ctrl+B)">${icon('bold')}</button>
              <button class="tb-btn" data-cmd="italic" data-tooltip="Italic (Ctrl+I)">${icon('italic')}</button>
              <button class="tb-btn" data-cmd="underline" data-tooltip="Underline (Ctrl+U)">${icon('underline')}</button>
              <span class="tb-sep"></span>
              <button class="tb-btn" data-cmd="insertUnorderedList" data-tooltip="Bulleted list">${icon('list')}</button>
              <button class="tb-btn" data-cmd="insertOrderedList" data-tooltip="Numbered list">${icon('list-ordered')}</button>
              <span class="tb-sep"></span>
              <button class="tb-btn" data-cmd="link" data-tooltip="Insert link">${icon('link')}</button>
              <button class="tb-btn" data-cmd="unlink" data-tooltip="Remove link">${icon('unlink')}</button>
              <button class="tb-btn" data-cmd="removeFormat" data-tooltip="Clear formatting">${icon('remove-formatting')}</button>
              <span class="tb-sep"></span>
              <button class="tb-btn" data-cmd="undo" data-tooltip="Undo (Ctrl+Z)">${icon('undo-2')}</button>
              <button class="tb-btn" data-cmd="redo" data-tooltip="Redo (Ctrl+Y)">${icon('redo-2')}</button>
              <div class="dropdown tb-right" data-dropdown>
                <button class="btn btn--ghost btn--sm" data-dropdown-toggle>${icon('braces')}Insert${icon('chevron-down')}</button>
                <div class="dropdown__menu dropdown__menu--right">
                  <button class="dropdown__item" data-insert="${esc(l.name)}">${icon('building-2')}Company name</button>
                  <button class="dropdown__item" data-insert="${esc(l.contactName || '[Nome contatto]')}">${icon('user')}Contact name</button>
                  <button class="dropdown__item" data-insert="${esc(l.website || '[Website]')}">${icon('globe')}Company website</button>
                  <button class="dropdown__item" data-insert="[Nome responsabile]">${icon('pen-line')}Sender name placeholder</button>
                </div></div>
            </div>
            <div class="editor-wrap">
              <div class="editor" id="editor" contenteditable="true" spellcheck="true" lang="it" aria-label="Email body" role="textbox" aria-multiline="true">${st.html}</div>
              <div class="editor-overlay" id="editorOverlay"><div class="ai-working">${icon('sparkles')}<span id="aiWorkingText">Generating suggestion…</span></div>
                <div class="skeleton skeleton--text" style="width:40%"></div><div class="skeleton skeleton--text" style="width:95%"></div><div class="skeleton skeleton--text" style="width:88%"></div><div class="skeleton skeleton--text" style="width:70%"></div><div class="skeleton skeleton--text" style="width:92%"></div></div>
            </div>
            <div class="editor-foot">
              <span id="wordCount" class="text-xs muted"></span>
              <span id="phCount" class="text-xs"></span>
              <label class="row text-xs muted attach-toggle"><span class="switch"><input type="checkbox" id="attachToggle" checked><span></span></span>Attach analysis report</label>
            </div>
          </div>
        </section>

        <!-- PREVIEW -->
        <section class="composer__col composer__preview">
          <div class="card preview-card">
            <div class="card__header"><div class="card__title">${icon('eye')}Email Preview</div>
              <div class="segmented" id="previewMode"><button data-pm="desktop" class="is-active">${icon('monitor')}Desktop</button><button data-pm="mobile">${icon('smartphone')}Mobile</button></div></div>
            <div class="preview-stage" id="previewStage">
              <div class="mail" id="mail">
                <div class="mail__head">
                  <div class="mail__subject" id="pvSubject"></div>
                  <div class="mail__from">
                    <span class="avatar">GB</span>
                    <div class="mail__addr"><div><strong>${esc(SENDER.name)}</strong> <span class="muted">&lt;${esc(SENDER.email)}&gt;</span></div>
                      <div class="text-xs muted">to <span id="pvTo"></span></div></div>
                    <span class="text-xs muted mail__date">${D.fmtDate(D.TODAY.toISOString(), true)}</span>
                  </div>
                </div>
                <div class="mail__body" id="pvBody"></div>
                <div class="mail__attach" id="pvAttach">
                  <div class="attach">${icon('file-text')}<div><strong>${esc(fileName)}</strong><small>PDF · 6 pages · 1.2 MB · demo</small></div><button class="icon-btn icon-btn--sm" data-demo="Report download from preview">${icon('download')}</button></div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- AI ASSISTANT -->
        <aside class="composer__col composer__ai">
          <div class="card ai-card">
            <div class="card__header"><div class="card__title">${icon('sparkles')}AI Assistant</div>
              <button class="icon-btn icon-btn--sm ai-close" id="aiClose" aria-label="Close assistant">${icon('x')}</button></div>
            <div class="card__body ai-body">
              <div class="callout">${icon('info')}<div>Simulated assistant — <strong>no AI API is connected</strong>. Actions apply prepared example texts. Use Undo to revert.</div></div>
              <div class="ai-actions">
                <button class="ai-action" data-ai="regenerate">${icon('refresh-cw')}<span><strong>Regenerate Email</strong><small>New version, same intent</small></span></button>
                <button class="ai-action" data-ai="professional">${icon('briefcase')}<span><strong>Improve Professional Tone</strong><small>More formal register</small></span></button>
                <button class="ai-action" data-ai="shorter">${icon('scissors')}<span><strong>Make It Shorter</strong><small>Under 80 words</small></span></button>
                <button class="ai-action" data-ai="findings">${icon('lightbulb')}<span><strong>Personalize with Findings</strong><small>Uses this lead's analysis</small></span></button>
                <button class="ai-action" data-ai="italian">${icon('spell-check')}<span><strong>Correct Italian</strong><small>Grammar & style review</small></span></button>
                <button class="ai-action" data-ai="approach">${icon('route')}<span><strong>Change Sales Approach</strong><small>Consultative, value, direct</small></span></button>
              </div>
              <div class="field">
                <label class="field__label" for="aiPrompt">Custom instruction</label>
                <textarea class="textarea" id="aiPrompt" rows="3" placeholder="Describe how you want to improve this email..."></textarea>
                <button class="btn btn--primary btn--sm" id="aiApply" style="align-self:flex-end">${icon('wand-2')}Apply</button>
              </div>
              <div class="ai-history"><div class="field__label">Recent changes</div><ul id="aiHistory"><li class="muted text-xs">No AI changes yet.</li></ul></div>
            </div>
          </div>
        </aside>
      </div>

      <div class="compliance">
        <div class="compliance__states">
          <div class="state-box"><span class="state-box__label">Approval status</span><span id="approvalState">${UI.badge(D.EMAIL_STATUS[meta.status].label, D.EMAIL_STATUS[meta.status].badge, { dot: true })}</span></div>
          <div class="state-box"><span class="state-box__label">Legal eligibility</span>${UI.badge('Not assessed', 'neutral', { icon: 'scale' })}</div>
          <div class="state-box"><span class="state-box__label">Email verification</span>${verified ? UI.badge('Technically valid', 'success', { icon: 'badge-check' }) : UI.badge('Not verified', 'neutral')}</div>
        </div>
        <p class="compliance__note">${icon('shield-alert')}<span><strong>Important:</strong> technical verification of an email address does not demonstrate legal authorization for commercial communications. Approval and legal eligibility are tracked as separate states and must both be confirmed before any contact.</span></p>
      </div>

      <div class="composer-footer">
        <div class="row row--wrap">
          <button class="btn btn--secondary" id="saveDraft">${icon('save')}Save Draft</button>
          <button class="btn btn--ghost" id="fullPreview">${icon('maximize-2')}Preview</button>
          <button class="btn btn--ghost" id="regenBtn">${icon('refresh-cw')}Regenerate</button>
          <button class="btn btn--ghost" id="downloadBtn">${icon('download')}Download</button>
        </div>
        <div class="row row--wrap">
          <button class="btn btn--secondary" disabled data-tooltip="Sending is disabled in the prototype">${icon('send')}Send</button>
          <button class="btn btn--primary" id="requestReview">${icon('user-check')}Request Review</button>
        </div>
      </div>`;

    refreshIcons(v);

    const editor = $('#editor');
    const subject = $('#subjectInput');

    /* ---- Preview sync ---- */
    function sync() {
      const html = sanitize(editor.innerHTML);
      $('#pvSubject').textContent = subject.value || '(no subject)';
      const to = $('#toInput').value.trim();
      const cn = $('#contactInput').value.trim();
      $('#pvTo').textContent = to ? (cn ? `${cn} <${to}>` : to) : '(no recipient)';
      $('#pvBody').innerHTML = highlightPlaceholders(html);
      $$('#pvBody a').forEach(a => { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener'); a.addEventListener('click', e => { e.preventDefault(); UI.demo('Opening links from the preview'); }); });
      $('#pvAttach').hidden = !st.attach;
      const text = editor.innerText.trim();
      const words = text ? text.split(/\s+/).length : 0;
      $('#wordCount').textContent = `${words} words · ${text.length} characters · ~${Math.max(1, Math.round(words / 200))} min read`;
      const ph = (text.match(/\[[^\]]{2,40}\]/g) || []).length;
      $('#phCount').innerHTML = ph ? `<span class="ph-warn">${icon('alert-triangle')}${ph} placeholder${ph > 1 ? 's' : ''} to fill</span>` : `<span class="ph-ok">${icon('check')}No placeholders left</span>`;
      refreshIcons($('#phCount'));
      $('#subjectCount').textContent = `${subject.value.length}/140`;
    }
    function markDirty() {
      st.dirty = true;
      const s = $('#saveState'); s.classList.add('is-dirty'); s.innerHTML = `${icon('circle-dot')}Unsaved changes`; refreshIcons(s);
    }
    function markSaved() {
      st.dirty = false;
      const s = $('#saveState'); s.classList.remove('is-dirty'); s.innerHTML = `${icon('check-circle-2')}All changes saved`; refreshIcons(s);
    }

    editor.addEventListener('input', () => { sync(); markDirty(); });
    subject.addEventListener('input', () => { sync(); markDirty(); });
    $('#toInput').addEventListener('input', () => { sync(); markDirty(); });
    $('#contactInput').addEventListener('input', () => { sync(); markDirty(); });
    $('#attachToggle').addEventListener('change', (e) => { st.attach = e.target.checked; sync(); markDirty(); });
    editor.addEventListener('paste', (e) => {
      // paste as plain text to keep formatting clean
      e.preventDefault();
      const txt = (e.clipboardData || window.clipboardData).getData('text/plain');
      document.execCommand('insertText', false, txt);
    });

    /* ---- Toolbar ---- */
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}
    function updateToolbar() {
      if (!editor.contains(document.getSelection().anchorNode)) return;
      ['bold', 'italic', 'underline', 'insertUnorderedList', 'insertOrderedList'].forEach(c => {
        const b = $(`[data-cmd="${c}"]`, v); if (!b) return;
        let on = false; try { on = document.queryCommandState(c); } catch (e) {}
        b.classList.toggle('is-active', on);
      });
    }
    document.addEventListener('selectionchange', updateToolbar);

    let savedRange = null;
    function saveSelection() { const s = document.getSelection(); if (s.rangeCount && editor.contains(s.anchorNode)) savedRange = s.getRangeAt(0).cloneRange(); }
    function restoreSelection() { editor.focus(); if (savedRange) { const s = document.getSelection(); s.removeAllRanges(); s.addRange(savedRange); } }
    editor.addEventListener('keyup', saveSelection);
    editor.addEventListener('mouseup', saveSelection);
    editor.addEventListener('blur', saveSelection);

    $('.toolbar', v).addEventListener('mousedown', (e) => { if (e.target.closest('.tb-btn')) e.preventDefault(); }); // keep selection
    $('.toolbar', v).addEventListener('click', (e) => {
      const b = e.target.closest('[data-cmd]');
      const ins = e.target.closest('[data-insert]');
      if (ins) { restoreSelection(); document.execCommand('insertText', false, ins.dataset.insert); sync(); markDirty(); return; }
      if (!b) return;
      const cmd = b.dataset.cmd;
      if (cmd === 'link') { saveSelection(); return linkDialog(); }
      editor.focus();
      document.execCommand(cmd, false, null);
      sync(); markDirty(); updateToolbar();
    });

    function linkDialog() {
      const selText = savedRange ? savedRange.toString() : '';
      modal({
        title: 'Insert link', iconName: 'link',
        body: `<div class="stack"><div class="field"><label class="field__label">Text</label><input class="input" id="lnkText" value="${esc(selText)}" placeholder="Link text"></div>
          <div class="field"><label class="field__label">URL</label><input class="input" id="lnkUrl" placeholder="https://www.example.com"></div></div>`,
        actions: [{ label: 'Cancel' }, { label: 'Insert link', variant: 'primary', onClick: (w) => {
          let url = $('#lnkUrl', w).value.trim();
          const text = $('#lnkText', w).value.trim() || url;
          if (!url) { toast('Please enter a URL', '', 'error'); return false; }
          if (!/^(https?:|mailto:)/i.test(url)) url = 'https://' + url;
          restoreSelection();
          if (savedRange && !savedRange.collapsed && text === selText) document.execCommand('createLink', false, url);
          else document.execCommand('insertHTML', false, `<a href="${esc(url)}">${esc(text)}</a>`);
          sync(); markDirty();
        } }],
        onOpen: (w) => setTimeout(() => $(selText ? '#lnkUrl' : '#lnkText', w).focus(), 60)
      });
    }

    /* ---- Replace body keeping undo history ---- */
    function replaceBody(html) {
      editor.focus();
      const sel = document.getSelection();
      const r = document.createRange(); r.selectNodeContents(editor);
      sel.removeAllRanges(); sel.addRange(r);
      const ok = document.execCommand('insertHTML', false, html);
      if (!ok) editor.innerHTML = html;
      sel.removeAllRanges();
      editor.scrollTop = 0;
      sync(); markDirty();
      editor.classList.add('flash'); setTimeout(() => editor.classList.remove('flash'), 900);
    }

    /* ---- AI simulation ---- */
    const AI_LABEL = { regenerate: 'Regenerated email', professional: 'Improved professional tone', shorter: 'Shortened email', findings: 'Personalized with findings', italian: 'Italian corrections', approach: 'Changed sales approach', custom: 'Custom instruction' };
    async function runAI(kind, payload, btn) {
      const overlay = $('#editorOverlay');
      $('#aiWorkingText').textContent = { regenerate: 'Regenerating email…', professional: 'Improving tone…', shorter: 'Condensing text…', findings: 'Adding analysis findings…', italian: 'Reviewing Italian…', approach: 'Rewriting with new approach…', custom: 'Applying your instruction…' }[kind];
      overlay.classList.add('is-on');
      $$('.ai-action, #aiApply', v).forEach(b => b.disabled = true);
      if (btn) btn.classList.add('is-busy');
      await new Promise(r => setTimeout(r, 1100 + Math.random() * 500));
      overlay.classList.remove('is-on');
      $$('.ai-action, #aiApply', v).forEach(b => b.disabled = false);
      if (btn) btn.classList.remove('is-busy');

      let html, note;
      switch (kind) {
        case 'regenerate': html = VARIANTS.regenerate(l, st.variant++); note = `Version ${st.variant + 1}`; break;
        case 'professional': html = VARIANTS.professional(l); note = 'Formal register'; break;
        case 'shorter': html = VARIANTS.shorter(l); note = 'Approx. 60 words'; break;
        case 'findings': html = VARIANTS.findings(l); note = `${Math.min(4, D.buildFindings(l).length)} findings used`; break;
        case 'approach': html = VARIANTS.approach[payload](l); note = { consultative: 'Consultative', value: 'Value-focused', direct: 'Brief & direct' }[payload]; break;
        case 'italian': {
          let cur = editor.innerHTML, n = 0;
          const fixes = [[/abbiamo avuto modo di consultare/g, 'abbiamo consultato con attenzione'], [/potrebbero essere migliorati/g, 'potrebbero essere ottimizzati'], [/E' /g, 'È '], [/ perchè/g, ' perché'], [/  +/g, ' ']];
          fixes.forEach(([re, rep]) => { if (re.test(cur)) { n++; cur = cur.replace(re, rep); } });
          if (n) { html = cur; note = `${n} stylistic improvement${n > 1 ? 's' : ''}`; }
          else { toast('No corrections needed', 'Grammar and spelling look correct (simulated check).', 'success'); addHistory('Italian check — no changes'); return; }
          break;
        }
        case 'custom': {
          const p = payload.toLowerCase();
          if (/(brev|cort|short|sintet)/.test(p)) { html = VARIANTS.shorter(l); note = 'Interpreted as: shorter'; }
          else if (/(formal|profession|elegant)/.test(p)) { html = VARIANTS.professional(l); note = 'Interpreted as: more formal'; }
          else if (/(dati|finding|analisi|specific|personal)/.test(p)) { html = VARIANTS.findings(l); note = 'Interpreted as: personalize'; }
          else {
            html = editor.innerHTML.replace(/(<p>Cordiali saluti,<\/p>)/, `<p><em>P.S. Restiamo a disposizione anche per una breve chiamata conoscitiva, nei giorni e negli orari a voi più comodi.</em></p>$1`);
            note = 'Added a closing P.S. (example)';
          }
          break;
        }
      }
      replaceBody(html);
      addHistory(`${AI_LABEL[kind]} · ${note}`);
      toast('Suggestion applied', `${AI_LABEL[kind]} (simulated). Press Undo to revert.`, 'success');
      if (window.innerWidth <= 1100) setMobileTab('editor');
    }
    function addHistory(text) {
      st.history.unshift({ text, at: new Date() });
      $('#aiHistory').innerHTML = st.history.slice(0, 5).map(h => `<li>${icon('sparkles')}<span>${esc(h.text)}</span><small>${h.at.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' })}</small></li>`).join('');
      refreshIcons($('#aiHistory'));
    }

    $('.ai-actions', v).addEventListener('click', (e) => {
      const b = e.target.closest('[data-ai]'); if (!b) return;
      const kind = b.dataset.ai;
      if (kind === 'approach') {
        modal({
          title: 'Change sales approach', iconName: 'route', subtitle: 'Choose the angle for the rewritten email.',
          body: `<div class="approach-list">${[['consultative', 'Consultative', 'Opens with a question and invites a conversation.'], ['value', 'Value-focused', 'Leads with business benefits: calls and bookings.'], ['direct', 'Brief & direct', 'Three sentences with a clear ask.']].map(([k, t, d], i) =>
            `<label class="approach"><input type="radio" name="appr" value="${k}" ${i === 0 ? 'checked' : ''}><span><strong>${t}</strong><small>${d}</small></span></label>`).join('')}</div>`,
          actions: [{ label: 'Cancel' }, { label: 'Rewrite email', variant: 'primary', icon: 'wand-2', onClick: (w) => { runAI('approach', $('input[name=appr]:checked', w).value, b); } }]
        });
        return;
      }
      if (kind === 'regenerate' || kind === 'professional' || kind === 'shorter' || kind === 'findings') runAI(kind, null, b);
      else runAI(kind, null, b);
    });
    $('#aiApply').addEventListener('click', () => {
      const p = $('#aiPrompt').value.trim();
      if (!p) { toast('Describe the change first', 'e.g. “Rendila più breve e cordiale”.', 'warning'); $('#aiPrompt').focus(); return; }
      runAI('custom', p, null);
      $('#aiPrompt').value = '';
    });

    /* ---- AI panel toggle / responsive tabs ---- */
    function setAI(open) {
      st.aiOpen = open;
      $('#composer').classList.toggle('has-ai', open);
      $('#aiToggle').setAttribute('aria-pressed', open);
      $('#aiToggle').classList.toggle('is-on', open);
      if (window.innerWidth <= 1100 && open) setMobileTab('ai');
    }
    $('#aiToggle').addEventListener('click', () => setAI(window.innerWidth <= 1100 ? true : !st.aiOpen));
    $('#aiClose').addEventListener('click', () => { if (window.innerWidth <= 1100) setMobileTab('editor'); else setAI(false); });
    $('#aiToggle').classList.toggle('is-on', st.aiOpen);

    function setMobileTab(t) {
      st.mobileTab = t;
      $('#composer').dataset.mtab = t;
      $$('#composerTabs button').forEach(b => b.classList.toggle('is-active', b.dataset.mtab === t));
    }
    $('#composerTabs').addEventListener('click', (e) => { const b = e.target.closest('[data-mtab]'); if (b) setMobileTab(b.dataset.mtab); });

    $('#previewMode').addEventListener('click', (e) => {
      const b = e.target.closest('[data-pm]'); if (!b) return;
      st.previewMode = b.dataset.pm;
      $$('#previewMode button').forEach(x => x.classList.toggle('is-active', x === b));
      $('#previewStage').classList.toggle('is-mobile', st.previewMode === 'mobile');
    });

    /* ---- Footer actions ---- */
    function saveDraft(silent) {
      const store = loadStore();
      const savedAt = new Date().toISOString();
      store[l.id] = { subject: subject.value, html: sanitize(editor.innerHTML), to: $('#toInput').value, contact: $('#contactInput').value, savedAt };
      const persisted = saveStore(store);
      Object.assign(meta, { subject: subject.value, html: sanitize(editor.innerHTML), updated: savedAt, by: D.currentUser.id });
      $('#lastModified').innerHTML = `${icon('clock')}Modified just now`; refreshIcons($('#lastModified'));
      markSaved();
      if (!silent) toast('Draft saved', persisted ? 'Saved in this browser (demo storage).' : 'Saved for this session.');
    }
    $('#saveDraft').addEventListener('click', async (e) => { await simulate(e.currentTarget, 500); saveDraft(); });
    const onKey = (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); saveDraft(); } };
    document.addEventListener('keydown', onKey);

    $('#regenBtn').addEventListener('click', async () => {
      const ok = await confirmDialog({ title: 'Regenerate the whole email?', text: 'The current body will be replaced with a new version. You can revert with Undo.', confirmLabel: 'Regenerate', iconName: 'refresh-cw' });
      if (ok) runAI('regenerate', null, null);
    });

    function emailDocument() {
      return `<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>${esc(subject.value)}</title>
<style>body{font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#111827;max-width:640px;margin:24px auto;padding:0 16px}a{color:#2563EB}.meta{color:#64748B;font-size:12px;border-bottom:1px solid #E2E8F0;padding-bottom:12px;margin-bottom:16px}.demo{background:#FFFBEB;border:1px solid #FDE68A;color:#92400E;padding:8px 12px;font-size:12px;border-radius:6px}</style></head><body>
<p class="demo">DEMO — contenuto fittizio, non autorizzato per l'invio.</p>
<div class="meta"><strong>From:</strong> ${esc(SENDER.name)} &lt;${esc(SENDER.email)}&gt;<br><strong>To:</strong> ${esc($('#toInput').value)}<br><strong>Subject:</strong> ${esc(subject.value)}${st.attach ? `<br><strong>Attachment:</strong> ${esc(fileName)}` : ''}</div>
${sanitize(editor.innerHTML)}
</body></html>`;
    }
    $('#downloadBtn').addEventListener('click', () => {
      UI.download(`email-draft-${l.id}.html`, emailDocument(), 'text/html');
      toast('Draft downloaded', `email-draft-${l.id}.html`);
    });

    $('#fullPreview').addEventListener('click', () => {
      if (window.innerWidth <= 1100) { setMobileTab('preview'); return; }
      modal({
        title: subject.value || '(no subject)', size: 'lg', subtitle: `From ${esc(SENDER.name)} · to ${esc($('#toInput').value || '—')}`,
        body: `<div class="mail mail--modal"><div class="mail__body">${highlightPlaceholders(sanitize(editor.innerHTML))}</div>${st.attach ? `<div class="mail__attach"><div class="attach">${icon('file-text')}<div><strong>${esc(fileName)}</strong><small>PDF · 6 pages · demo</small></div></div></div>` : ''}</div>`,
        actions: [{ label: 'Close' }]
      });
    });

    $('#requestReview').addEventListener('click', () => {
      const ph = (editor.innerText.match(/\[[^\]]{2,40}\]/g) || []).length;
      if (meta.status === 'review') { toast('Already in review', 'This draft is waiting for approval.', 'info'); return; }
      modal({
        title: 'Request review', iconName: 'user-check',
        subtitle: 'A reviewer will check content and approve the draft. Approval does not assess legal eligibility.',
        body: `<div class="stack">
          ${ph ? `<div class="callout callout--warning">${icon('alert-triangle')}<div>${ph} placeholder${ph > 1 ? 's are' : ' is'} still in the email (e.g. [Nome responsabile]). You can still request review.</div></div>` : ''}
          ${!$('#toInput').value.trim() ? `<div class="callout callout--warning">${icon('alert-triangle')}<div>No recipient address set.</div></div>` : ''}
          <div class="field"><label class="field__label">Reviewer</label><select class="select" id="rvUser"><option value="SC">Sara Conti — Outreach Lead</option><option value="MR">Marco Rossi — Account Manager</option></select></div>
          <div class="field"><label class="field__label">Note for reviewer (optional)</label><textarea class="textarea" id="rvNote" rows="3" placeholder="e.g. Please check the tone of the second paragraph."></textarea></div>
          <label class="row text-sm"><input type="checkbox" class="checkbox" id="rvAck"> I understand that approval and legal eligibility are separate checks.</label>
        </div>`,
        actions: [{ label: 'Cancel' }, { label: 'Send for review', variant: 'primary', icon: 'send', onClick: async (w, b) => {
          if (!$('#rvAck', w).checked) { toast('Please confirm the acknowledgement', '', 'warning'); return false; }
          await simulate(b, 700);
          saveDraft(true);
          meta.status = 'review';
          const reviewer = D.users[$('#rvUser', w).value].name;
          const badge = UI.badge(D.EMAIL_STATUS.review.label, D.EMAIL_STATUS.review.badge, { dot: true });
          $('#approvalBadge').innerHTML = badge; $('#approvalState').innerHTML = badge;
          D.activity.unshift({ leadId: l.id, activity: 'Email sent to review', icon: 'send', status: 'Pending Review', badge: 'warning', date: new Date(D.TODAY).toISOString(), by: D.currentUser.id });
          if (l.status !== 'email') l.status = 'email';
          Nav.renderSidebar('emails:drafts'); refreshIcons($('#sidebarNav'));
          toast('Review requested', `${reviewer} has been notified (simulated).`);
        } }]
      });
    });

    // Warn before leaving with unsaved changes
    const beforeUnload = (e) => { if (st.dirty) { e.preventDefault(); e.returnValue = ''; } };
    window.addEventListener('beforeunload', beforeUnload);

    sync();
    if (stored) { st.attach = true; }

    return {
      crumbs: [{ label: 'Outreach', href: '#/emails/drafts' }, { label: 'Email Drafts', href: '#/emails/drafts' }, { label: l.name }],
      cleanup: () => {
        if (st.dirty) { saveDraft(true); toast('Draft auto-saved', l.name, 'info', 2200); }
        document.removeEventListener('selectionchange', updateToolbar);
        document.removeEventListener('keydown', onKey);
        window.removeEventListener('beforeunload', beforeUnload);
      }
    };
  }

  Views.composer = render;
})();

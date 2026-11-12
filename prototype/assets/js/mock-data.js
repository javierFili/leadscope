/* ==========================================================
   MOCK DATA — fictitious, for prototype/demo purposes only.
   Domains use the reserved ".example" TLD (RFC 2606).
   Phone numbers are simulated and not real contacts.
   ========================================================== */
(function () {
  'use strict';

  const TODAY = new Date('2026-11-10T10:30:00');

  const users = {
    GB: { id: 'GB', name: 'Giulia Bianchi', role: 'Sales Analyst' },
    MR: { id: 'MR', name: 'Marco Rossi', role: 'Account Manager' },
    LF: { id: 'LF', name: 'Luca Ferri', role: 'Web Analyst' },
    SC: { id: 'SC', name: 'Sara Conti', role: 'Outreach Lead' },
    SYS: { id: 'SYS', name: 'System', role: 'Automation' }
  };
  const currentUser = users.GB;

  /* status keys:
     new       → New discovery (not enriched yet)
     pending   → Pending analysis
     analyzed  → Website analyzed
     report    → Report generated
     email     → Email drafted
  */
  const STATUS = {
    new:      { label: 'New',              badge: 'neutral', icon: 'sparkles' },
    pending:  { label: 'Pending Analysis', badge: 'warning', icon: 'clock' },
    analyzed: { label: 'Analyzed',         badge: 'primary', icon: 'scan-search' },
    report:   { label: 'Report Ready',     badge: 'info',    icon: 'file-text' },
    email:    { label: 'Email Drafted',    badge: 'success', icon: 'mail-check' }
  };

  const OPPORTUNITY = {
    high:    { label: 'High',    badge: 'danger' },
    medium:  { label: 'Medium',  badge: 'warning' },
    low:     { label: 'Low',     badge: 'success' },
    pending: { label: 'Pending', badge: 'neutral' }
  };

  const leads = [
    { id: 'da-mario', name: 'Ristorante Da Mario', category: 'Restaurant', address: 'Via della Scala 18', area: 'Trastevere', cap: '00153',
      website: 'www.damario.example', email: 'info@damario.example', phone: '+39 06 0000 1001', contactName: 'Mario Ricci', contactRole: 'Owner',
      websiteScore: 48, opportunityScore: 82, status: 'email', lastAnalysis: '2026-11-08T16:42:00', discovered: '2026-10-28T09:12:00',
      sources: ['Google Places', 'OpenStreetMap', 'PagineGialle', 'Hunter'], favorite: true, rating: 4.4, reviews: 812, owner: 'GB',
      hours: 'Tue–Sun 12:00–15:00, 19:00–23:00 · Mon closed', social: { instagram: '@damario.trastevere', facebook: 'facebook.example/damario' }, vat: 'IT0000000001 (simulated)' },
    { id: 'roma-antica', name: 'Trattoria Roma Antica', category: 'Trattoria', address: 'Via dei Coronari 41', area: 'Centro Storico', cap: '00186',
      website: 'www.romaantica.example', email: 'prenotazioni@romaantica.example', phone: '+39 06 0000 1002', contactName: 'Laura Moretti', contactRole: 'Manager',
      websiteScore: 39, opportunityScore: 88, status: 'report', lastAnalysis: '2026-11-07T11:05:00', discovered: '2026-10-28T09:12:00',
      sources: ['Google Places', 'PagineGialle', 'Apollo'], favorite: true, rating: 4.2, reviews: 1290, owner: 'MR',
      hours: 'Daily 12:00–23:30', social: { instagram: '@romaantica', facebook: null }, vat: null },
    { id: 'bella-napoli', name: 'Pizzeria Bella Napoli', category: 'Pizzeria', address: 'Via Tuscolana 210', area: 'Appio Latino', cap: '00181',
      website: 'www.bellanapoli-roma.example', email: 'ciao@bellanapoli-roma.example', phone: '+39 06 0000 1003', contactName: null, contactRole: null,
      websiteScore: 62, opportunityScore: 64, status: 'analyzed', lastAnalysis: '2026-11-06T15:20:00', discovered: '2026-10-29T14:30:00',
      sources: ['Google Places', 'OpenStreetMap', 'TomTom'], favorite: false, rating: 4.5, reviews: 640, owner: 'LF',
      hours: 'Daily 18:30–00:00', social: { instagram: '@bellanapoli.roma', facebook: 'facebook.example/bellanapoliroma' }, vat: null },
    { id: 'osteria-borgo', name: 'Osteria del Borgo', category: 'Osteria', address: 'Borgo Pio 72', area: 'Prati', cap: '00193',
      website: 'www.osteriadelborgo.example', email: 'info@osteriadelborgo.example', phone: '+39 06 0000 1004', contactName: 'Paolo Greco', contactRole: 'Owner',
      websiteScore: 44, opportunityScore: 79, status: 'report', lastAnalysis: '2026-11-05T10:10:00', discovered: '2026-10-27T08:00:00',
      sources: ['Google Places', 'OpenStreetMap', 'PagineGialle', 'Hunter'], favorite: false, rating: 4.3, reviews: 455, owner: 'GB',
      hours: 'Mon–Sat 12:00–15:00, 19:00–23:00', social: { instagram: '@osteriadelborgo', facebook: null }, vat: 'IT0000000004 (simulated)' },
    { id: 'la-pergola', name: 'Ristorante La Pergola', category: 'Restaurant', address: 'Via Cavour 154', area: 'Monti', cap: '00184',
      website: 'www.lapergola-monti.example', email: 'info@lapergola-monti.example', phone: '+39 06 0000 1005', contactName: 'Elena Fontana', contactRole: 'Marketing',
      websiteScore: 81, opportunityScore: 32, status: 'analyzed', lastAnalysis: '2026-11-04T09:45:00', discovered: '2026-10-25T16:00:00',
      sources: ['Google Places', 'TomTom', 'Apollo'], favorite: false, rating: 4.7, reviews: 1920, owner: 'MR',
      hours: 'Tue–Sat 19:00–23:30', social: { instagram: '@lapergola.monti', facebook: 'facebook.example/lapergolamonti' }, vat: null },
    { id: 'san-lorenzo', name: 'Trattoria San Lorenzo', category: 'Trattoria', address: 'Via dei Volsci 33', area: 'San Lorenzo', cap: '00185',
      website: 'www.trattoriasanlorenzo.example', email: null, phone: '+39 06 0000 1006', contactName: null, contactRole: null,
      websiteScore: null, opportunityScore: null, status: 'pending', lastAnalysis: null, discovered: '2026-11-09T07:40:00',
      sources: ['Google Places', 'OpenStreetMap'], favorite: false, rating: 4.1, reviews: 233, owner: 'LF',
      hours: 'Daily 12:30–15:00, 19:30–23:00', social: { instagram: null, facebook: null }, vat: null },
    { id: 'vesuvio', name: 'Pizzeria Vesuvio', category: 'Pizzeria', address: 'Via Marmorata 95', area: 'Testaccio', cap: '00153',
      website: 'www.pizzeriavesuvio.example', email: 'ordini@pizzeriavesuvio.example', phone: '+39 06 0000 1007', contactName: 'Antonio Esposito', contactRole: 'Owner',
      websiteScore: 35, opportunityScore: 91, status: 'analyzed', lastAnalysis: '2026-11-09T13:15:00', discovered: '2026-11-02T10:00:00',
      sources: ['Google Places', 'PagineGialle', 'Hunter'], favorite: true, rating: 4.0, reviews: 377, owner: 'SC',
      hours: 'Wed–Mon 18:00–23:30', social: { instagram: '@vesuvio.testaccio', facebook: null }, vat: null },
    { id: 'caffe-centrale', name: 'Caffè Centrale', category: 'Café & Bar', address: 'Piazza di Pietra 12', area: 'Centro Storico', cap: '00186',
      website: null, email: null, phone: '+39 06 0000 1008', contactName: null, contactRole: null,
      websiteScore: null, opportunityScore: null, status: 'new', lastAnalysis: null, discovered: '2026-11-10T06:55:00',
      sources: ['OpenStreetMap'], favorite: false, rating: 4.3, reviews: 158, owner: 'SYS',
      hours: 'Daily 07:00–20:00', social: { instagram: null, facebook: null }, vat: null },
    { id: 'il-giardino', name: 'Ristorante Il Giardino', category: 'Restaurant', address: 'Viale Parioli 60', area: 'Parioli', cap: '00197',
      website: 'www.ilgiardino-parioli.example', email: 'eventi@ilgiardino-parioli.example', phone: '+39 06 0000 1009', contactName: 'Chiara Romano', contactRole: 'Events Manager',
      websiteScore: 57, opportunityScore: 71, status: 'email', lastAnalysis: '2026-11-03T17:30:00', discovered: '2026-10-22T09:30:00',
      sources: ['Google Places', 'TomTom', 'PagineGialle', 'Apollo'], favorite: false, rating: 4.4, reviews: 702, owner: 'SC',
      hours: 'Daily 12:00–15:00, 19:00–23:30', social: { instagram: '@ilgiardino.parioli', facebook: 'facebook.example/ilgiardinoparioli' }, vat: 'IT0000000009 (simulated)' },
    { id: 'trastevere', name: 'Osteria Trastevere', category: 'Osteria', address: 'Vicolo del Cinque 9', area: 'Trastevere', cap: '00153',
      website: 'www.osteriatrastevere.example', email: 'info@osteriatrastevere.example', phone: '+39 06 0000 1010', contactName: null, contactRole: null,
      websiteScore: 52, opportunityScore: 68, status: 'analyzed', lastAnalysis: '2026-11-08T09:00:00', discovered: '2026-10-30T11:20:00',
      sources: ['Google Places', 'OpenStreetMap', 'Hunter'], favorite: false, rating: 4.2, reviews: 980, owner: 'GB',
      hours: 'Daily 12:00–23:00', social: { instagram: '@osteria.trastevere', facebook: null }, vat: null },
    { id: 'roma-mia', name: 'Pizzeria Roma Mia', category: 'Pizzeria', address: 'Via del Pigneto 118', area: 'Pigneto', cap: '00176',
      website: 'www.romamia-pizza.example', email: null, phone: '+39 06 0000 1011', contactName: null, contactRole: null,
      websiteScore: null, opportunityScore: null, status: 'pending', lastAnalysis: null, discovered: '2026-11-09T08:15:00',
      sources: ['Google Places', 'TomTom'], favorite: false, rating: 4.6, reviews: 289, owner: 'LF',
      hours: 'Tue–Sun 18:30–23:30', social: { instagram: '@romamia.pigneto', facebook: null }, vat: null },
    { id: 'la-piazza', name: 'Ristorante La Piazza', category: 'Restaurant', address: 'Piazza Navona 27', area: 'Centro Storico', cap: '00186',
      website: 'www.lapiazza-navona.example', email: 'booking@lapiazza-navona.example', phone: '+39 06 0000 1012', contactName: 'Roberto Galli', contactRole: 'General Manager',
      websiteScore: 73, opportunityScore: 45, status: 'analyzed', lastAnalysis: '2026-11-02T14:00:00', discovered: '2026-10-20T10:00:00',
      sources: ['Google Places', 'OpenStreetMap', 'TomTom', 'Apollo'], favorite: false, rating: 3.9, reviews: 2410, owner: 'MR',
      hours: 'Daily 11:30–23:30', social: { instagram: '@lapiazza.navona', facebook: 'facebook.example/lapiazzanavona' }, vat: 'IT0000000012 (simulated)' },
    { id: 'antico-forno', name: 'Antico Forno Testaccio', category: 'Bakery', address: 'Via Galvani 24', area: 'Testaccio', cap: '00153',
      website: 'www.anticofornotestaccio.example', email: 'info@anticofornotestaccio.example', phone: '+39 06 0000 1013', contactName: null, contactRole: null,
      websiteScore: 66, opportunityScore: 58, status: 'analyzed', lastAnalysis: '2026-11-01T12:30:00', discovered: '2026-10-21T13:00:00',
      sources: ['OpenStreetMap', 'PagineGialle'], favorite: false, rating: 4.5, reviews: 412, owner: 'LF',
      hours: 'Mon–Sat 07:00–19:30', social: { instagram: '@anticoforno.testaccio', facebook: null }, vat: null },
    { id: 'enoteca-monti', name: 'Enoteca Monti', category: 'Wine Bar', address: 'Via Panisperna 51', area: 'Monti', cap: '00184',
      website: 'www.enotecamonti.example', email: 'cantina@enotecamonti.example', phone: '+39 06 0000 1014', contactName: 'Davide Marino', contactRole: 'Sommelier & Owner',
      websiteScore: 41, opportunityScore: 76, status: 'report', lastAnalysis: '2026-11-06T18:20:00', discovered: '2026-10-26T15:45:00',
      sources: ['Google Places', 'PagineGialle', 'Hunter', 'Apollo'], favorite: false, rating: 4.6, reviews: 530, owner: 'SC',
      hours: 'Tue–Sun 17:00–01:00', social: { instagram: '@enoteca.monti', facebook: null }, vat: null },
    { id: 'gelateria-eur', name: 'Gelateria del Lago', category: 'Café & Bar', address: 'Viale America 101', area: 'EUR', cap: '00144',
      website: 'www.gelateriadellago.example', email: 'info@gelateriadellago.example', phone: '+39 06 0000 1015', contactName: null, contactRole: null,
      websiteScore: 87, opportunityScore: 24, status: 'analyzed', lastAnalysis: '2026-10-31T10:00:00', discovered: '2026-10-18T09:00:00',
      sources: ['Google Places', 'TomTom'], favorite: false, rating: 4.8, reviews: 1104, owner: 'MR',
      hours: 'Daily 11:00–23:00', social: { instagram: '@gelateria.dellago', facebook: 'facebook.example/gelateriadellago' }, vat: null },
    { id: 'osteria-ostiense', name: 'Osteria Ostiense', category: 'Osteria', address: 'Via Ostiense 152', area: 'Ostiense', cap: '00154',
      website: null, email: null, phone: '+39 06 0000 1016', contactName: null, contactRole: null,
      websiteScore: null, opportunityScore: null, status: 'new', lastAnalysis: null, discovered: '2026-11-10T06:55:00',
      sources: ['Google Places'], favorite: false, rating: 4.0, reviews: 96, owner: 'SYS',
      hours: 'Mon–Sat 12:00–15:00, 19:30–23:00', social: { instagram: null, facebook: null }, vat: null }
  ];

  leads.forEach(l => { l.city = 'Rome'; l.country = 'Italy'; });

  /* ---------- Derived helpers ---------- */
  function opportunityLevel(lead) {
    if (lead.opportunityScore == null) return 'pending';
    if (lead.opportunityScore >= 70) return 'high';
    if (lead.opportunityScore >= 40) return 'medium';
    return 'low';
  }
  function contactAvailability(lead) {
    if (lead.email && lead.phone) return 'email-phone';
    if (lead.email) return 'email';
    if (lead.phone) return 'phone';
    return 'none';
  }
  const CONTACT_LABEL = { 'email-phone': 'Email + Phone', email: 'Email only', phone: 'Phone only', none: 'No contact' };

  function getLead(id) { return leads.find(l => l.id === id); }

  /* ---------- Website analysis generator ----------
     Deterministic: all metrics are derived from websiteScore so that every
     lead has coherent numbers (Da Mario → 48/100 → LCP 4.8s, etc.).          */
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function rate(value, good, poor) { return value <= good ? 'good' : value <= poor ? 'warn' : 'poor'; }

  function buildAnalysis(lead) {
    const s = lead.websiteScore;
    if (s == null) return null;
    const d = 100 - s;
    const perf = {
      score: clamp(s - 7, 5, 99),
      metrics: [
        { key: 'LCP', name: 'Largest Contentful Paint', value: +(1.6 + d * 0.062).toFixed(1), unit: 's', good: 2.5, poor: 4.0,
          desc: 'Time until the largest visible element (usually the hero image) is rendered.' },
        { key: 'INP', name: 'Interaction to Next Paint', value: Math.round(120 + d * 3.85), unit: 'ms', good: 200, poor: 500,
          desc: 'Responsiveness: delay between a user interaction and the next visual update.' },
        { key: 'CLS', name: 'Cumulative Layout Shift', value: +(0.02 + d * 0.0037).toFixed(2), unit: '', good: 0.1, poor: 0.25,
          desc: 'Visual stability: how much content unexpectedly moves while loading.' },
        { key: 'FCP', name: 'First Contentful Paint', value: +(1.1 + d * 0.035).toFixed(1), unit: 's', good: 1.8, poor: 3.0,
          desc: 'Time until the first text or image is painted on screen.' },
        { key: 'TTFB', name: 'Time to First Byte', value: +(0.35 + d * 0.0165).toFixed(2), unit: 's', good: 0.8, poor: 1.8,
          desc: 'Server response time before the browser receives the first byte.' }
      ].map(m => Object.assign(m, { rating: rate(m.value, m.good, m.poor) }))
    };

    // check(threshold): pass if s ≥ t+8, warn if s ≥ t-8, else fail
    function check(t) { return s >= t + 8 ? 'pass' : s >= t - 8 ? 'warn' : 'fail'; }

    const groups = [
      { key: 'mobile', title: 'Mobile Experience', icon: 'smartphone', score: clamp(s - 10, 5, 98), items: [
        { name: 'Mobile Friendly', status: check(40), prov: 'auto', detail: s >= 48 ? 'Viewport meta tag present; content fits screen width.' : 'Viewport meta present but content overflows on 375px screens.' },
        { name: 'Responsive Layout', status: check(55), prov: 'auto', detail: 'Layout tested at 375px, 768px and 1280px breakpoints.' },
        { name: 'Navigation', status: check(62), prov: 'auto', detail: s < 62 ? 'Hamburger menu hidden behind fixed banner; 3 taps to reach the menu page.' : 'Navigation reachable within one tap.' },
        { name: 'Touch Targets', status: check(58), prov: 'auto', detail: s < 58 ? '14 tap targets smaller than 44×44px detected.' : 'Tap targets meet recommended size.' },
        { name: 'Typography', status: check(45), prov: 'auto', detail: s < 45 ? 'Body text renders at 12px on mobile.' : 'Base font size ≥ 16px on mobile.' }
      ]},
      { key: 'seo', title: 'SEO', icon: 'search', score: clamp(s + 4, 5, 98), items: [
        { name: 'Page Title', status: check(30), prov: 'verified', detail: `"Home | ${lead.name}" — 28 characters.` },
        { name: 'Meta Description', status: check(60), prov: 'verified', detail: s < 60 ? 'Missing on 4 of 6 crawled pages.' : 'Present on all crawled pages.' },
        { name: 'H1 Structure', status: check(52), prov: 'verified', detail: s < 52 ? 'Homepage contains 3 H1 elements; menu page has none.' : 'One H1 per page.' },
        { name: 'Sitemap', status: check(50), prov: 'verified', detail: s < 50 ? '/sitemap.xml returned 404.' : '/sitemap.xml found (12 URLs).' },
        { name: 'Robots.txt', status: check(20), prov: 'verified', detail: '/robots.txt found; no blocking rules.' },
        { name: 'Structured Data', status: check(70), prov: 'verified', detail: s < 70 ? 'No schema.org Restaurant / LocalBusiness markup.' : 'LocalBusiness schema detected.' },
        { name: 'Image Alt Attributes', status: check(56), prov: 'auto', detail: s < 56 ? '23 of 31 images missing alt text.' : 'Most images have descriptive alt text.' }
      ]},
      { key: 'security', title: 'Security', icon: 'shield-check', score: clamp(s + 22, 5, 99), items: [
        { name: 'HTTPS', status: check(15), prov: 'verified', detail: 'Site served over HTTPS.' },
        { name: 'TLS Certificate', status: check(20), prov: 'verified', detail: 'Valid certificate, expires in 74 days (simulated).' },
        { name: 'HTTP Redirect', status: check(35), prov: 'verified', detail: s >= 35 ? 'http:// redirects to https:// (301).' : 'http:// does not redirect.' },
        { name: 'Security Headers', status: check(64), prov: 'verified', detail: s < 64 ? 'Missing CSP, X-Frame-Options and HSTS.' : 'HSTS and X-Content-Type-Options present.' }
      ]},
      { key: 'design', title: 'Design & UX', icon: 'layout-template', score: clamp(s - 3, 5, 98), items: [
        { name: 'Navigation Clarity', status: check(55), prov: 'auto', detail: 'Automated heuristic review of menu labels and depth.' },
        { name: 'Visual Hierarchy', status: check(46), prov: 'auto', detail: 'Contrast of headings vs. body and CTA prominence.' },
        { name: 'Content Organization', status: check(50), prov: 'auto', detail: 'Menu published as a PDF download rather than a web page.' },
        { name: 'Accessibility', status: check(60), prov: 'auto', detail: s < 60 ? '7 text elements below WCAG AA contrast ratio.' : 'Minor contrast issues only.' },
        { name: 'Contact Visibility', status: check(58), prov: 'auto', detail: s < 58 ? 'Phone and address only shown in footer.' : 'Contact details visible above the fold.' }
      ]},
      { key: 'contact', title: 'Contactability', icon: 'contact', score: clamp(s + 12, 5, 98), items: [
        { name: 'Email', status: lead.email ? 'pass' : 'fail', prov: lead.email ? 'verified' : 'na', detail: lead.email ? `${lead.email} — found on contact page.` : 'No email address found.' },
        { name: 'Phone', status: lead.phone ? 'pass' : 'fail', prov: lead.phone ? 'verified' : 'na', detail: lead.phone ? `${lead.phone} — matches Google Places listing.` : 'No phone found.' },
        { name: 'Contact Form', status: check(55), prov: 'auto', detail: s < 55 ? 'No contact form detected.' : 'Contact form detected on /contatti.' },
        { name: 'Address', status: 'pass', prov: 'verified', detail: `${lead.address}, ${lead.cap} Roma` },
        { name: 'Social Networks', status: lead.social.instagram ? 'pass' : 'warn', prov: lead.social.instagram ? 'verified' : 'na', detail: [lead.social.instagram, lead.social.facebook].filter(Boolean).join(' · ') || 'No social profiles linked.' },
        { name: 'Reservation Links', status: s >= 65 ? 'pass' : 'na', prov: s >= 65 ? 'auto' : 'na', detail: s >= 65 ? 'Online booking widget detected.' : 'Not available — no booking system detected.' }
      ]}
    ];
    return { perf, groups, analyzedAt: lead.lastAnalysis, pagesCrawled: 6, engine: 'Demo analyzer v0.3 (simulated)' };
  }

  function buildFindings(lead) {
    const a = buildAnalysis(lead);
    if (!a) return [];
    const base = 'https://' + lead.website;
    const lcp = a.perf.metrics[0];
    const all = [
      { id: 'f1', category: 'Mobile Experience', icon: 'smartphone', title: 'Poor mobile navigation', min: 62,
        severity: lead.websiteScore < 50 ? 'high' : 'medium',
        evidence: 'Menu toggle overlapped by fixed cookie banner at 375px width; 14 undersized tap targets.',
        url: base + '/', description: 'Visitors on smartphones struggle to reach the menu and booking information, which is the main entry point for restaurant traffic (~70% mobile).',
        recommendation: 'Introduce a sticky, compact mobile header with direct “Menu” and “Call” actions and enlarge tap targets to ≥ 44px.' },
      { id: 'f2', category: 'Performance', icon: 'gauge', title: 'Slow page loading', min: 66,
        severity: lcp.rating === 'poor' ? 'high' : 'medium',
        evidence: `LCP ${lcp.value}s (good ≤ 2.5s). Hero image 2.4 MB uncompressed JPEG.`,
        url: base + '/', description: 'The homepage hero image delays the main content. Slow loading increases bounce rate, particularly on mobile networks.',
        recommendation: 'Serve hero image in WebP/AVIF at responsive sizes, enable lazy loading for below-the-fold images and add caching headers.' },
      { id: 'f3', category: 'SEO', icon: 'search', title: 'Missing SEO metadata', min: 60,
        severity: 'medium',
        evidence: 'Meta description missing on 4 of 6 pages; homepage has 3 H1 elements.',
        url: base + '/menu', description: 'Search engines show auto-generated snippets, reducing click-through from local searches such as “ristorante trastevere”.',
        recommendation: 'Write unique titles and meta descriptions per page and keep a single descriptive H1.' },
      { id: 'f4', category: 'Design & UX', icon: 'phone-call', title: 'Weak contact visibility', min: 58,
        severity: 'medium',
        evidence: 'Phone number and address appear only in the footer; no click-to-call link.',
        url: base + '/contatti', description: 'Customers looking to book or find the restaurant must scroll to the bottom of every page.',
        recommendation: 'Add a visible click-to-call button and opening hours in the header and on the homepage.' },
      { id: 'f5', category: 'SEO', icon: 'braces', title: 'Missing structured data', min: 70,
        severity: 'low',
        evidence: 'No schema.org Restaurant or LocalBusiness JSON-LD detected.',
        url: base + '/', description: 'Without structured data, search engines cannot reliably display opening hours, price range and menu in rich results.',
        recommendation: 'Add Restaurant JSON-LD with address, opening hours, cuisine, price range and menu URL.' }
    ];
    return all.filter(f => lead.websiteScore < f.min + 8);
  }

  /* ---------- Data sources ---------- */
  const PROVIDERS = [
    { name: 'Google Places', icon: 'map-pin', type: 'Business listings', fields: 'Name, address, phone, rating, hours' },
    { name: 'OpenStreetMap', icon: 'map', type: 'Open geodata', fields: 'Address, coordinates, category' },
    { name: 'TomTom', icon: 'navigation', type: 'POI data', fields: 'Address, category, coordinates' },
    { name: 'PagineGialle', icon: 'book-open', type: 'Business directory', fields: 'Phone, category, website' },
    { name: 'Hunter', icon: 'at-sign', type: 'Email discovery', fields: 'Email, verification status' },
    { name: 'Apollo', icon: 'users', type: 'Contact enrichment', fields: 'Contact name, role' }
  ];

  /* ---------- Activity ---------- */
  const activity = [
    { leadId: 'da-mario', activity: 'Email draft updated', icon: 'mail', status: 'Draft', badge: 'neutral', date: '2026-11-10T09:48:00', by: 'GB' },
    { leadId: 'caffe-centrale', activity: 'Company discovered', icon: 'sparkles', status: 'New', badge: 'primary', date: '2026-11-10T06:55:00', by: 'SYS' },
    { leadId: 'osteria-ostiense', activity: 'Company discovered', icon: 'sparkles', status: 'New', badge: 'primary', date: '2026-11-10T06:55:00', by: 'SYS' },
    { leadId: 'vesuvio', activity: 'Website analysis completed', icon: 'scan-search', status: 'Completed', badge: 'success', date: '2026-11-09T13:15:00', by: 'LF' },
    { leadId: 'roma-mia', activity: 'Website analysis failed (timeout)', icon: 'alert-triangle', status: 'Failed', badge: 'danger', date: '2026-11-09T11:02:00', by: 'SYS' },
    { leadId: 'da-mario', activity: 'Website analysis completed', icon: 'scan-search', status: 'Completed', badge: 'success', date: '2026-11-08T16:42:00', by: 'LF' },
    { leadId: 'roma-antica', activity: 'Report generated', icon: 'file-text', status: 'Ready', badge: 'info', date: '2026-11-07T11:20:00', by: 'MR' },
    { leadId: 'il-giardino', activity: 'Email sent to review', icon: 'send', status: 'Pending Review', badge: 'warning', date: '2026-11-06T17:05:00', by: 'SC' },
    { leadId: 'enoteca-monti', activity: 'Contact enriched', icon: 'user-plus', status: 'Completed', badge: 'success', date: '2026-11-06T10:40:00', by: 'SYS' },
    { leadId: 'osteria-borgo', activity: 'Report generated', icon: 'file-text', status: 'Ready', badge: 'info', date: '2026-11-05T10:30:00', by: 'GB' }
  ];

  /* ---------- Background jobs ---------- */
  const jobs = [
    { id: 'j1', name: 'Restaurant discovery in Rome', detail: 'Google Places · OSM · 14 areas', status: 'running', progress: 64, started: '09:12', eta: '~6 min' },
    { id: 'j2', name: 'Website analysis', detail: 'Batch of 24 websites', status: 'running', progress: 38, started: '09:40', eta: '~12 min' },
    { id: 'j3', name: 'Contact enrichment', detail: 'Hunter · Apollo · 18 leads', status: 'completed', progress: 100, started: '08:05', eta: 'Finished 08:21' },
    { id: 'j4', name: 'Report generation', detail: '6 PDF reports queued', status: 'pending', progress: 0, started: '—', eta: 'Queued' },
    { id: 'j5', name: 'Website analysis · Pizzeria Roma Mia', detail: 'Request timed out after 30s', status: 'failed', progress: 22, started: '11:02', eta: 'Retry available' }
  ];

  /* ---------- Notifications ---------- */
  const notifications = [
    { icon: 'scan-search', tone: 'primary', title: 'Analysis completed', text: 'Pizzeria Vesuvio scored 35/100 — high opportunity.', time: '2h ago', href: '#/lead/vesuvio', unread: true },
    { icon: 'alert-triangle', tone: 'danger', title: 'Analysis failed', text: 'Pizzeria Roma Mia — request timed out.', time: '23h ago', href: '#/lead/roma-mia', unread: true },
    { icon: 'send', tone: 'warning', title: 'Review requested', text: 'Sara Conti requested review for Ristorante Il Giardino.', time: '4d ago', href: '#/composer/il-giardino', unread: true },
    { icon: 'sparkles', tone: 'success', title: '2 new companies discovered', text: 'Centro Storico and Ostiense search finished.', time: 'Today 06:55', href: '#/leads/new', unread: false }
  ];

  /* ---------- Chart series ---------- */
  function series(days) {
    const out = { labels: [], discovered: [], analyzed: [] };
    for (let i = days - 1; i >= 0; i--) {
      const d = new Date(TODAY); d.setDate(d.getDate() - i);
      out.labels.push(d);
      const t = days - i;
      const wave = Math.sin(t / 3.1) * 4 + Math.cos(t / 7.3) * 3;
      const weekend = [0, 6].includes(d.getDay()) ? -5 : 0;
      const disc = Math.max(2, Math.round(16 + wave + weekend + t * (30 / days) * 0.25));
      out.discovered.push(disc);
      out.analyzed.push(Math.max(1, Math.round(disc * 0.72 + Math.sin(t / 2.3) * 2)));
    }
    return out;
  }

  /* ---------- Emails ---------- */
  const EMAIL_STATUS = {
    draft:   { label: 'Draft', badge: 'neutral' },
    review:  { label: 'Pending Review', badge: 'warning' },
    approved:{ label: 'Approved', badge: 'success' }
  };
  const emails = {
    'da-mario':      { status: 'draft',   updated: '2026-11-10T09:48:00', by: 'GB', lang: 'Italian' },
    'il-giardino':   { status: 'review',  updated: '2026-11-06T17:05:00', by: 'SC', lang: 'Italian' },
    'roma-antica':   { status: 'approved',updated: '2026-11-07T15:10:00', by: 'MR', lang: 'Italian' },
    'enoteca-monti': { status: 'draft',   updated: '2026-11-06T18:40:00', by: 'SC', lang: 'Italian' },
    'osteria-borgo': { status: 'review',  updated: '2026-11-05T12:00:00', by: 'GB', lang: 'Italian' }
  };

  /* ---------- Formatting ---------- */
  const MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  function fmtDate(iso, withTime) {
    if (!iso) return '—';
    const d = new Date(iso);
    const s = `${MONTHS[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
    return withTime ? `${s} · ${String(d.getHours()).padStart(2,'0')}:${String(d.getMinutes()).padStart(2,'0')}` : s;
  }
  function fmtRelative(iso) {
    if (!iso) return '—';
    const diff = (TODAY - new Date(iso)) / 60000;
    if (diff < 1) return 'just now';
    if (diff < 60) return `${Math.round(diff)} min ago`;
    if (diff < 60 * 24) return `${Math.round(diff / 60)}h ago`;
    const days = Math.round(diff / 1440);
    if (days === 1) return 'yesterday';
    if (days < 7) return `${days} days ago`;
    return fmtDate(iso);
  }
  function initials(name) {
    return name.replace(/^(Ristorante|Trattoria|Pizzeria|Osteria|Caffè|Enoteca|Gelateria|Antico)\s+/i, '')
      .split(/\s+/).filter(w => w.length > 2 || /^[A-Z]/.test(w)).slice(0, 2).map(w => w[0]).join('').toUpperCase();
  }
  const LOGO_COLORS = ['#1E40AF', '#0F766E', '#7C3AED', '#B45309', '#BE123C', '#0369A1', '#4D7C0F', '#334155'];
  function logoColor(id) { let h = 0; for (const c of id) h = (h * 31 + c.charCodeAt(0)) >>> 0; return LOGO_COLORS[h % LOGO_COLORS.length]; }

  window.AppData = {
    TODAY, users, currentUser, leads, STATUS, OPPORTUNITY, CONTACT_LABEL, PROVIDERS,
    activity, jobs, notifications, emails, EMAIL_STATUS,
    kpis: [
      { key: 'companies', label: 'Total Companies', value: 1248, delta: 8.2, icon: 'building-2', desc: 'Across 6 cities and 14 categories', href: '#/leads' },
      { key: 'new', label: 'New Leads', value: 186, delta: 12.4, icon: 'sparkles', desc: 'Discovered in the selected period', href: '#/leads/new' },
      { key: 'analyzed', label: 'Websites Analyzed', value: 892, delta: 5.1, icon: 'scan-search', desc: '71% of companies with a website', href: '#/leads/analyzed' },
      { key: 'high', label: 'High Opportunities', value: 214, delta: 3.6, icon: 'target', desc: 'Opportunity score ≥ 70', href: '#/leads?opportunity=high' },
      { key: 'reports', label: 'Reports Generated', value: 356, delta: -2.3, icon: 'file-text', desc: 'PDF analysis reports', href: '#/reports' },
      { key: 'emails', label: 'Pending Emails', value: 28, delta: -9.7, icon: 'mail', desc: 'Drafts awaiting review', href: '#/emails/review', invert: true }
    ],
    opportunityDistribution: { high: 214, medium: 398, low: 280, pending: 356 },
    funnel: [
      { label: 'Discovered', value: 1248 },
      { label: 'Enriched', value: 1034 },
      { label: 'Analyzed', value: 892 },
      { label: 'Reports Generated', value: 356 },
      { label: 'Emails Prepared', value: 142 },
      { label: 'Approved', value: 61 }
    ],
    series, getLead, opportunityLevel, contactAvailability, buildAnalysis, buildFindings,
    fmtDate, fmtRelative, initials, logoColor
  };
})();

/* ==========================================================
   App bootstrap
   ========================================================== */
(function () {
  'use strict';
  function start() {
    if (!window.lucide) console.warn('[LeadScope] Lucide icons not loaded (offline?). Icons will be hidden.');
    if (!window.Chart) console.warn('[LeadScope] Chart.js not loaded (offline?). Charts will show a fallback.');
    window.Nav.init();
    window.UI.refreshIcons(document);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();

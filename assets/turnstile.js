(() => {
  'use strict';
  function render() {
    if (!window.turnstile) return;
    document.querySelectorAll('[data-lwfl-turnstile]:not([data-lwfl-widget])').forEach(element => {
      if (!element.getClientRects().length) return;
      try {
        const id = window.turnstile.render(element, {
          sitekey: element.dataset.sitekey,
          action: element.dataset.action,
          size: 'flexible',
          'response-field-name': 'lwfl_turnstile_response'
        });
        if (id !== undefined) element.dataset.lwflWidget = String(id);
      } catch (_) { /* Retry when the form becomes visible. */ }
    });
  }
  window.lwflTurnstileReady = render;
  document.addEventListener('lwfl:shown', render);
  document.addEventListener('click', () => {
    if (document.querySelector('[data-lwfl-turnstile]:not([data-lwfl-widget])')) setTimeout(render, 350);
  });
  new MutationObserver(records => {
    if (records.some(record => record.addedNodes.length)) render();
  }).observe(document.documentElement, {childList: true, subtree: true});
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render);
  else render();
})();

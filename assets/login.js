/* Native forms remain usable without JavaScript when optional Turnstile is off. */
(() => {
  'use strict';
  function setup(root) {
    if (root.dataset.ready) return;
    root.dataset.ready = '1';
    const panels = [...root.querySelectorAll('[data-panel]')];
    const controls = [...root.querySelectorAll('[data-target], [data-password]')];
    const header = root.querySelector('[data-email-header]');
    const tabs = [...root.querySelectorAll('[role="tab"]')];
    controls.forEach(button => { button.hidden = false; });
    if (header) root.querySelectorAll('[data-form-heading]').forEach(heading => { heading.hidden = true; });
    tabs.forEach(tab => {
      const panel = panels.find(panel => panel.id === tab.getAttribute('aria-controls'));
      if (panel) { panel.setAttribute('role', 'tabpanel'); panel.setAttribute('aria-labelledby', tab.id); }
    });
    function show(name, focus) {
      const target = panels.find(panel => panel.dataset.panel === name);
      if (!target) return;
      panels.forEach(panel => { panel.hidden = panel !== target; });
      if (header) header.hidden = name === 'choices';
      root.querySelectorAll('[data-target]').forEach(button => {
        const selected = button.dataset.target === name;
        if (tabs.includes(button)) {
          button.setAttribute('aria-selected', String(selected));
          button.tabIndex = selected ? 0 : -1;
        } else button.setAttribute('aria-expanded', String(selected));
      });
      root.querySelectorAll('[data-password]').forEach(button => {
        const input = document.getElementById(button.dataset.password);
        if (input) input.type = 'password';
        button.setAttribute('aria-pressed', 'false');
        button.textContent = lwflLoginI18n.show; button.setAttribute('aria-label', lwflLoginI18n.revealLabel);
      });
      if (focus) (target.querySelector('input:not([type="hidden"])') || target.querySelector('.lwfl-email, a, button'))?.focus();
      root.dispatchEvent(new Event('lwfl:shown', {bubbles:true}));
    }
    root.addEventListener('click', event => {
      const button = event.target.closest('[data-target], [data-password]');
      if (!button || !root.contains(button)) return;
      if (button.dataset.target) show(button.dataset.target, !tabs.includes(button));
      else {
        const input = document.getElementById(button.dataset.password);
        if (!input || !root.contains(input)) return;
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.textContent = visible ? lwflLoginI18n.hide : lwflLoginI18n.show;
        button.setAttribute('aria-label', visible ? lwflLoginI18n.concealLabel : lwflLoginI18n.revealLabel);
        button.setAttribute('aria-pressed', String(visible));
      }
    });
    root.addEventListener('keydown', event => {
      const index = tabs.indexOf(event.target);
      if (index < 0 || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 :
        (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
      show(tabs[next].dataset.target, false);
      tabs[next].focus();
    });
    show(root.dataset.initial, false);
  }
  function scan(node) {
    if (!(node instanceof Element) && node !== document) return;
    if (node.matches?.('[data-lwfl]')) setup(node);
    node.querySelectorAll('[data-lwfl]').forEach(setup);
  }
  scan(document);
  // Builders may insert an entire widget. Observe added nodes only; never replace forms.
  new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(scan)))
    .observe(document.body, {childList:true, subtree:true});
})();

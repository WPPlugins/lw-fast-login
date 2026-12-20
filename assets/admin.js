(() => {
  'use strict';
  const i18n = window.lwflAdminI18n || {};
  document.body.classList.add('lwfl-admin-active');
  document.querySelectorAll('.lwfl-secret-toggle').forEach(button => {
    button.hidden = false;
    const label = button.getAttribute('aria-label');
    button.addEventListener('click', () => {
      const input = document.getElementById(button.getAttribute('aria-controls'));
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.textContent = show ? i18n.hide : i18n.show;
      button.setAttribute('aria-label', show ? button.dataset.lwflHideLabel : label);
      button.setAttribute('aria-pressed', String(show));
    });
  });
  const settings = document.querySelector('.lwfl-settings');
  const form = settings?.closest('form');
  const account = settings?.querySelector('[data-lwfl-preview-style]');
  const mobile = settings?.querySelector('[data-lwfl-preview-mobile]');
  const menuTarget = settings?.querySelector('#lwfl-menu-target');
  const syncPreview = () => {
    if (!form || !settings) return;
    const buttonStyle = form.querySelector('input[name="lwfl_settings[button_style]"]:checked');
    const mobileDesign = form.querySelector('input[name="lwfl_settings[mobile_design]"]:checked');
    const selectedPlaces = form.querySelectorAll('input[type="checkbox"][name^="lwfl_settings[placements]"]:checked').length + (menuTarget?.value ? 1 : 0);
    const placementSummary = settings.querySelector('[data-lwfl-summary="placements"]');
    const buttonSummary = settings.querySelector('[data-lwfl-summary="buttons"]');
    const captchaSummary = settings.querySelector('[data-lwfl-summary="captcha"]');
    const captchaEnabled = form.querySelector('input[name="lwfl_settings[turnstile][enabled]"]');
    if (placementSummary && i18n.places) placementSummary.textContent = i18n.places.replace(/%(?:\d+\$)?d/, selectedPlaces);
    if (buttonSummary && buttonStyle) buttonSummary.textContent = buttonStyle.value === 'solid' ? i18n.buttonSolid : i18n.buttonClassic;
    if (captchaSummary && captchaEnabled) captchaSummary.textContent = captchaEnabled.checked ? i18n.captchaOn : i18n.captchaOff;
    if (account && buttonStyle) account.dataset.lwflPreviewStyle = buttonStyle.value;
    if (mobile && mobileDesign) mobile.dataset.lwflPreviewMobile = mobileDesign.value;
    form.querySelectorAll('[data-lwfl-copy]').forEach(input => {
      settings.querySelectorAll('[data-lwfl-preview-label="' + input.dataset.lwflCopy + '"]').forEach(label => {
        label.textContent = input.value.trim() || input.placeholder;
      });
    });
  };
  form?.addEventListener('input', syncPreview);
  form?.addEventListener('change', syncPreview);
  form?.addEventListener('reset', () => requestAnimationFrame(syncPreview));
  const tabs = [...(settings?.querySelectorAll('[data-lwfl-preview-tab]') || [])];
  const activatePreview = position => {
    tabs.forEach(tab => {
      const selected = tab.dataset.lwflPreviewTab === position;
      tab.setAttribute('aria-selected', String(selected));
      tab.tabIndex = selected ? 0 : -1;
    });
    if (account) account.hidden = position !== 'account';
    if (mobile) mobile.hidden = position !== 'mobile';
  };
  menuTarget?.addEventListener('change', () => activatePreview('mobile'));
  settings?.querySelectorAll('.lwfl-mobile-design input[type="radio"]').forEach(radio => {
    const showMobile = () => activatePreview('mobile');
    radio.addEventListener('click', showMobile);
    radio.addEventListener('change', showMobile);
  });
  tabs.forEach(button => {
    button.addEventListener('click', () => activatePreview(button.dataset.lwflPreviewTab));
    button.addEventListener('keydown', event => {
      let next = -1;
      if (event.key === 'ArrowRight') next = (tabs.indexOf(button) + 1) % tabs.length;
      if (event.key === 'ArrowLeft') next = (tabs.indexOf(button) + tabs.length - 1) % tabs.length;
      if (event.key === 'Home') next = 0;
      if (event.key === 'End') next = tabs.length - 1;
      if (next < 0) return;
      event.preventDefault();
      tabs[next].click();
      tabs[next].focus();
    });
  });
  settings?.querySelectorAll('.lwfl-setting').forEach(section => {
    section.addEventListener('toggle', () => {
      if (section.open) document.dispatchEvent(new Event('lwfl:shown'));
    });
  });
  syncPreview();
  document.querySelectorAll('[data-lwfl-turnstile-test]').forEach(section => {
    const button = section.querySelector('[data-lwfl-test-button]');
    const status = section.querySelector('[data-lwfl-test-status]');
    const widget = section.querySelector('[data-lwfl-turnstile]');
    if (!button || !status || !widget) return;
    const heading = section.closest('#lwfl-captcha')?.querySelector(':scope > summary');
    const icon = heading?.querySelector('.lwfl-row-icon');
    const badge = heading?.querySelector('.lwfl-row-badge');
    const message = (text, result) => {
      status.textContent = text;
      status.classList.toggle('is-success', result === true);
      status.classList.toggle('is-error', result === false);
    };
    button.addEventListener('click', async () => {
      const id = widget.dataset.lwflWidget;
      const token = id && window.turnstile?.getResponse(id);
      if (!token) { message(i18n.testMissing, false); return; }
      button.disabled = true;
      message(i18n.testRunning, null);
      try {
        const body = new URLSearchParams({action:'lwfl_test_turnstile', nonce:section.dataset.nonce, lwfl_turnstile_response:token});
        const response = await fetch(section.dataset.endpoint, {method:'POST', credentials:'same-origin', body});
        const data = await response.json();
        message(data?.data?.message || i18n.testUnknown, data?.success === true);
        const summary = data?.data?.summary;
        if (icon && badge && typeof summary?.ready === 'boolean' && typeof summary.label === 'string') {
          icon.classList.toggle('is-ready', summary.ready);
          badge.textContent = summary.label;
        }
      } catch (_) { message(i18n.testNetwork, false); }
      finally {
        button.disabled = false;
        window.turnstile?.reset(id);
      }
    });
  });
})();

(() => {
  const panel = document.querySelector('.lwfl-catalog-panel');
  if (!panel) return;
  const filters = panel.querySelector('.lwfl-catalog-filters');
  filters.hidden = false;
  filters.addEventListener('click', event => {
    const selected = event.target.closest('button[data-edition]');
    if (!selected) return;
    filters.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button === selected)));
    panel.querySelectorAll('article').forEach(card => {
      card.hidden = selected.dataset.edition !== 'all' && card.dataset.edition !== selected.dataset.edition;
    });
  });
  const dialog = panel.querySelector('dialog');
  if (!dialog?.showModal) return;
  panel.addEventListener('click', event => {
    const link = event.target.closest('.lwfl-catalog-open');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const thumbnail = link.querySelector('img');
    const artwork = dialog.querySelector('img');
    dialog.querySelector('h3').textContent = thumbnail.alt;
    artwork.alt = thumbnail.alt;
    artwork.src = link.href;
    dialog.showModal();
  });
  dialog.querySelector('button').addEventListener('click', () => dialog.close());
})();

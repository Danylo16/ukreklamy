/* UKreklamy v1.17 — reversible progressive disclosure. */
(() => {
  'use strict';
  function init() {
    const section = document.getElementById('services');
    const wrapper = document.getElementById('ukr-services-more-wrap');
    const button = document.getElementById('ukr-services-more');
    if (!section || !wrapper || !button) return;
    const items = [...section.querySelectorAll('.servicegrid > .ukr-category--extra')];
    if (!items.length) return;
    const label = button.querySelector('span');
    const original = label.innerHTML;
    const path = button.querySelector('svg path');
    const originalPath = path?.getAttribute('d');
    section.classList.add('ukr-catalog-ready');
    wrapper.hidden = false;
    button.addEventListener('click', () => {
      const open = button.getAttribute('aria-expanded') !== 'true';
      if (!open) {
        items.forEach(item => {
          item.querySelector('.ukr-category-trigger[aria-expanded="true"]')?.click();
        });
      }
      items.forEach(item => item.classList.toggle('is-visible', open));
      button.setAttribute('aria-expanded', String(open));
      if (open) label.textContent = 'Показати менше';
      else label.innerHTML = original;
      if (path) path.setAttribute('d', open ? 'M6 12h12' : originalPath);
      if (!open) button.focus({preventScroll: true});
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
})();

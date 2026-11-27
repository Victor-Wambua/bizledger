// BizLedger: small vanilla enhancements. No frameworks, no CDN.
(function () {
  'use strict';
  const root = document.documentElement;
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => Array.from(c.querySelectorAll(s));

  // theme
  $$('[data-theme-toggle]').forEach(b => b.addEventListener('click', () => {
    const dark = root.getAttribute('data-theme') === 'dark' || (!root.getAttribute('data-theme') && matchMedia('(prefers-color-scheme: dark)').matches);
    const next = dark ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('bl-theme', next); } catch (e) { /* storage unavailable */ }
  }));

  // bottom sheets
  const scrim = $('[data-scrim]');
  function closeSheets() { $$('.sheet').forEach(s => s.classList.add('hide')); scrim && scrim.classList.add('hide'); }
  $$('[data-open-sheet]').forEach(b => b.addEventListener('click', () => {
    closeSheets();
    const s = $('#sheet-' + b.dataset.openSheet);
    if (s) { s.classList.remove('hide'); scrim && scrim.classList.remove('hide'); const f = $('input,select,button', s); f && f.focus(); }
  }));
  $$('[data-close-sheet]').forEach(b => b.addEventListener('click', closeSheets));
  scrim && scrim.addEventListener('click', closeSheets);
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeSheets(); $$('dialog[open]').forEach(d => d.close()); } });

  // dialogs
  $$('[data-dialog]').forEach(b => b.addEventListener('click', () => { const d = document.getElementById(b.dataset.dialog); d && d.showModal(); }));
  $$('[data-close-dialog]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); b.closest('dialog').close(); }));

  // auto-submit selects and print buttons (no inline handlers)
  $$('select[data-autosubmit]').forEach(s => s.addEventListener('change', () => s.form && s.form.submit()));
  $$('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));

  // client-side validation hints (server is authoritative)
  $$('form[data-validate]').forEach(f => f.addEventListener('submit', e => {
    if (!f.checkValidity()) { e.preventDefault(); f.reportValidity(); }
  }));

  // confirm-with-reason buttons: <button data-reason-for="form-id">
  $$('[data-toggle]').forEach(b => b.addEventListener('click', () => { const t = document.getElementById(b.dataset.toggle); if (t) { t.classList.toggle('hide'); const i = $('input,select,textarea', t); i && !t.classList.contains('hide') && i.focus(); } }));

  // keyboard shortcuts on reconcile + categorise: elements with data-key="a|r|1..4|s"
  document.addEventListener('keydown', e => {
    if (e.target.closest('input,textarea,select') || e.ctrlKey || e.metaKey || e.altKey) return;
    const el = $('[data-key="' + e.key.toLowerCase() + '"]');
    if (el) { e.preventDefault(); el.click(); }
  });

  // swipe on the categorise card (touch): right = accept, left = skip
  const card = $('[data-swipe]');
  if (card) {
    let x0 = null;
    card.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; }, { passive: true });
    card.addEventListener('touchmove', e => { if (x0 !== null) card.style.transform = 'translateX(' + (e.touches[0].clientX - x0) + 'px)'; }, { passive: true });
    card.addEventListener('touchend', e => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0; x0 = null; card.style.transform = '';
      if (dx > 90) { const a = $('[data-accept]'); a && a.click(); } else if (dx < -90) { const s = $('[data-skip]'); s && s.click(); }
    });
  }
})();

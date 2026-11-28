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

  // bottom sheets: focus moves in, Tab stays inside, Escape or Cancel closes and returns focus to the opener
  const scrim = $('[data-scrim]');
  let opener = null;
  const focusable = c => $$('a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])', c).filter(el => el.offsetParent !== null);
  function closeSheets() {
    const wasOpen = $$('.sheet').some(s => !s.classList.contains('hide'));
    $$('.sheet').forEach(s => s.classList.add('hide')); scrim && scrim.classList.add('hide');
    if (wasOpen && opener && document.contains(opener)) opener.focus();
    opener = null;
  }
  $$('[data-open-sheet]').forEach(b => b.addEventListener('click', () => {
    closeSheets();
    const s = $('#sheet-' + b.dataset.openSheet);
    if (s) { opener = b; s.classList.remove('hide'); scrim && scrim.classList.remove('hide'); const f = focusable(s)[0]; f && f.focus(); }
  }));
  $$('[data-close-sheet]').forEach(b => b.addEventListener('click', closeSheets));
  scrim && scrim.addEventListener('click', closeSheets);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeSheets(); $$('dialog[open]').forEach(d => d.close()); return; }
    if (e.key !== 'Tab') return;
    const open = $$('.sheet').find(s => !s.classList.contains('hide'));
    if (!open) return;
    const items = focusable(open);
    if (!items.length) return;
    const first = items[0], last = items[items.length - 1];
    if (!open.contains(document.activeElement)) { e.preventDefault(); first.focus(); }
    else if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  // dialogs
  $$('[data-dialog]').forEach(b => b.addEventListener('click', () => { const d = document.getElementById(b.dataset.dialog); d && d.showModal(); }));
  $$('[data-close-dialog]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); b.closest('dialog').close(); }));

  // wide tables that scroll sideways must be reachable by keyboard: make them labelled, focusable regions
  function markScrollable() {
    $$('.tbl-wrap').forEach(w => {
      const scrolls = w.scrollWidth > w.clientWidth + 1;
      if (scrolls && !w.hasAttribute('tabindex')) {
        const box = w.closest('.card,section,main');
        const h = box && $('h2,h1', box);
        w.setAttribute('tabindex', '0'); w.setAttribute('role', 'region');
        w.setAttribute('aria-label', (h ? h.textContent.trim() + ': ' : '') + 'table, scrolls sideways');
        w.dataset.autoScroll = '1';
      } else if (!scrolls && w.dataset.autoScroll) {
        w.removeAttribute('tabindex'); w.removeAttribute('role'); w.removeAttribute('aria-label'); delete w.dataset.autoScroll;
      }
    });
  }
  markScrollable(); addEventListener('resize', markScrollable);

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

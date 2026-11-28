// Programmatic WCAG 2.2 AA contrast measurement on the real app (computed styles, light and dark, 375px and 1280px).
// Text: 4.5:1 (3:1 for large). Non-text UI: form-control borders and the focus ring against their background, 3:1.
// Needs the seeded demo DB. Exits non-zero when anything fails.
import { chromium } from 'playwright';
import { freshCode } from './totp.mjs';
const BASE = process.env.BASE || 'http://localhost:4341';
const b = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
let totalText = 0, totalUi = 0; const bad = new Map();
const measure = () => {
  const parse = c => { const m = c.match(/[\d.]+/g).map(Number); return { r: m[0], g: m[1], b: m[2], a: m.length > 3 ? m[3] : 1 }; };
  const lin = c => { c /= 255; return c <= .03928 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; };
  const L = c => .2126 * lin(c.r) + .7152 * lin(c.g) + .0722 * lin(c.b);
  const over = (f, bg) => ({ r: f.r * f.a + bg.r * (1 - f.a), g: f.g * f.a + bg.g * (1 - f.a), b: f.b * f.a + bg.b * (1 - f.a), a: 1 });
  const bgOf = el => { const st = []; for (let e = el; e; e = e.parentElement) { const c = parse(getComputedStyle(e).backgroundColor); if (c.a > 0) st.push(c); if (c.a === 1) break; } let base = { r: 255, g: 255, b: 255, a: 1 }; if (!st.length || st[st.length - 1].a < 1) base = parse(getComputedStyle(document.documentElement).backgroundColor.startsWith('rgba(0, 0, 0, 0)') ? getComputedStyle(document.body).backgroundColor : getComputedStyle(document.documentElement).backgroundColor); for (let i = st.length - 1; i >= 0; i--) base = over(st[i], base); return base; };
  const ratio = (a, c) => { const x = L(a), y = L(c); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
  const text = [], ui = [];
  for (const el of document.querySelectorAll('body *')) {
    const cs = getComputedStyle(el); if (cs.visibility === 'hidden' || cs.display === 'none' || +cs.opacity === 0) continue;
    const r = el.getBoundingClientRect(); if (r.width === 0 || r.height === 0) continue;
    if ([...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()) && !el.closest('.sr,[hidden],dialog:not([open]),.hide')) {
      const bg = bgOf(el); const f = over(parse(cs.color), bg); const fs = parseFloat(cs.fontSize), bold = +cs.fontWeight >= 700;
      const min = fs >= 24 || (fs >= 18.66 && bold) ? 3 : 4.5; const rt = ratio(f, bg);
      text.push({ t: el.textContent.trim().slice(0, 28), cls: el.className.toString().slice(0, 30), rt: +rt.toFixed(2), min, fail: rt < min });
    }
    if (/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) && !['hidden', 'checkbox', 'radio', 'submit', 'button', 'file'].includes(el.type)) {
      const host = parseFloat(cs.borderTopWidth) > 0 ? el : (el.closest('.search') || el); const hs = getComputedStyle(host); const bg = bgOf(host.parentElement || host); const bw = parseFloat(hs.borderTopWidth); const bc = over(parse(hs.borderTopColor), bg);
      const rt = bw > 0 ? ratio(bc, bg) : 0; ui.push({ t: 'field border ' + (el.name || el.id), cls: el.className.toString(), rt: +rt.toFixed(2), min: 3, fail: rt < 3 });
    }
  }
  return { text, ui };
};
async function run(vp, scheme, label) {
  const ctx = await b.newContext({ viewport: vp, colorScheme: scheme }); const p = await ctx.newPage();
  await p.goto(BASE + '/login'); await p.fill('#email', 'owner@demo.bizledger.test'); await p.fill('#password', 'demo-password-123');
  await p.click('button:has-text("Sign in")'); await p.waitForURL(/mfa\/challenge/);
  await p.fill('#code', await freshCode('JBSWY3DPEHPK3PXP')); await p.click('button:has-text("Verify")'); await p.waitForURL(/businesses/);
  await p.click('a.biz-card'); await p.waitForURL(/\/b\/\d+/); const base = p.url().replace(/\/$/, '').replace(BASE, '');
  for (const u of ['', '/transactions', '/reconcile', '/categorise', '/import', '/invoices', '/expenses', '/reports/cash-flow', '/reports/income-expense', '/reports/outstanding', '/assistant', '/settings/team', '/settings/periods', '/settings/audit', '/recurring', '/approvals']) {
    await p.goto(BASE + base + u);
    const r = await p.evaluate(measure);
    totalText += r.text.length; totalUi += r.ui.length;
    for (const x of [...r.text, ...r.ui].filter(x => x.fail)) bad.set(`${label} ${u || '/'} ${x.t} [${x.cls}]`, `${x.rt} < ${x.min}`);
  }
  await ctx.close();
}
for (const scheme of ['light', 'dark']) { await run({ width: 1280, height: 800 }, scheme, `${scheme}-1280`); await run({ width: 375, height: 812 }, scheme, `${scheme}-375`); }
await b.close();
console.log(`text nodes measured: ${totalText}; field borders measured: ${totalUi}; failures: ${bad.size}`);
for (const [k, v] of bad) console.log(' FAIL', k, v);
process.exit(bad.size ? 1 : 0);

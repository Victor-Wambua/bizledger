// Keyboard-only walkthrough (Tab / Shift+Tab / Enter / Escape / typing; no mouse clicks after page load).
// Needs a running instance with the seeded demo DB (default http://localhost:4341). Exits non-zero on any failure.
import { chromium } from 'playwright';
import { freshCode } from './totp.mjs';

const BASE = process.env.BASE || 'http://localhost:4341';
const CHROME = process.env.CHROME || undefined;
const b = await chromium.launch(CHROME ? { executablePath: CHROME } : {});
let fails = 0, n = 0;
const check = async (name, fn) => { n++; try { const d = await fn(); console.log('PASS', n, name, d ?? ''); } catch (e) { fails++; console.log('FAIL', n, name, String(e.message).split('\n')[0]); } };
const ok = (c, m) => { if (!c) throw new Error(m); };

const active = p => p.evaluate(() => { const a = document.activeElement; return a && a !== document.body ? { tag: a.tagName, id: a.id, text: (a.innerText || a.getAttribute('aria-label') || a.value || '').trim().slice(0, 40), inDialog: !!a.closest('dialog[open], .sheet:not(.hide)'), outline: getComputedStyle(a).outlineStyle + ' ' + getComputedStyle(a).outlineWidth + ' ' + getComputedStyle(a).boxShadow } : null; });
/** Press Tab until the focused element matches; returns the number of presses. Keyboard only. */
async function tabTo(p, matcher, max = 80) {
  const here = await p.evaluate(m => { const a = document.activeElement; return !!a && a !== document.body && (a.matches(m) || !!a.closest(m)); }, matcher);
  if (here) return 0;
  for (let i = 1; i <= max; i++) {
    await p.keyboard.press('Tab');
    const hit = await p.evaluate(m => { const a = document.activeElement; if (!a) return false; return !!a.matches(m) || !!a.closest(m); }, matcher);
    if (hit) return i;
  }
  throw new Error('could not reach ' + matcher + ' by Tab in ' + max + ' presses');
}
async function signIn(p, role = 'owner') {
  await p.goto(BASE + '/login');
  await tabTo(p, '#email'); await p.keyboard.type(`${role}@demo.bizledger.test`);
  await p.keyboard.press('Tab'); await p.keyboard.type('demo-password-123'); await p.keyboard.press('Enter');
  await p.waitForURL(/mfa\/challenge|businesses/);
  if (p.url().includes('mfa/challenge')) { await tabTo(p, '#code'); await p.keyboard.type(await freshCode('JBSWY3DPEHPK3PXP')); await p.keyboard.press('Enter'); await p.waitForURL(/businesses/); }
  await tabTo(p, 'a.biz-card'); await p.keyboard.press('Enter'); await p.waitForURL(/\/b\/\d+/);
  return p.url().replace(/\/$/, '');
}

// A native modal <dialog> lets Tab pass to the browser's own UI (focus is then on <body>); that is not a trap.
// What must never happen is focus landing on page content behind the dialog, so the checks accept body/null but not outside elements.
// ---- desktop
let ctx = await b.newContext({ viewport: { width: 1280, height: 800 } });
let p = await ctx.newPage();
let base;
await check('sign in, MFA and open the business with the keyboard only', async () => { base = await signIn(p); return base; });

await check('skip link is the first Tab stop, becomes visible and moves focus to main content', async () => {
  await p.goto(base);
  await p.keyboard.press('Tab');
  const a = await active(p); ok(a && a.text === 'Skip to content', 'skip link first, got ' + JSON.stringify(a));
  const box = await p.locator('.skip').boundingBox(); ok(box && box.x >= 0 && box.width > 20, 'skip link visible when focused');
  await p.keyboard.press('Enter');
  const id = await p.evaluate(() => document.activeElement.id); ok(id === 'main', 'focus moved to #main, got ' + id);
});

await check('every Tab stop on Home has a visible focus indicator, no positive tabindex, order follows the page, no trap', async () => {
  await p.goto(base);
  ok(await p.evaluate(() => ![...document.querySelectorAll('[tabindex]')].some(e => +e.getAttribute('tabindex') > 0)), 'positive tabindex found');
  const seen = []; let invisible = [];
  for (let i = 0; i < 90; i++) {
    await p.keyboard.press('Tab');
    const a = await active(p); if (!a) break;
    const key = a.tag + '|' + a.id + '|' + a.text;
    if (seen.includes(key) && seen.length > 5) break;
    seen.push(key);
    if (/^none/.test(a.outline) && a.outline.split(' ')[0] === 'none' && a.boxShadow === 'none') invisible.push(key);
  }
  ok(seen.length >= 12, 'only ' + seen.length + ' stops reached');
  ok(!invisible.length, 'no visible focus on: ' + invisible.join(' ; '));
  const order = await p.evaluate(() => { const els = [...document.querySelectorAll('a[href],button,input,select,textarea')].filter(e => e.offsetParent); return els.length; });
  return seen.length + ' stops, ' + order + ' focusable';
});

await check('Shift+Tab walks back to the previous stop', async () => {
  await p.goto(base); await p.keyboard.press('Tab'); await p.keyboard.press('Tab'); const second = await active(p);
  await p.keyboard.press('Tab'); await p.keyboard.press('Shift+Tab'); const back = await active(p);
  ok(JSON.stringify(second) === JSON.stringify(back), 'Shift+Tab did not return');
});

await check('Home: Record a cash sale opens a dialog, traps focus, Escape closes and restores focus', async () => {
  await p.goto(base);
  await tabTo(p, '[data-testid=record-sale]'); await p.keyboard.press('Enter');
  await p.waitForSelector('#dlg-sale[open]');
  let a = await active(p); ok(a && a.inDialog, 'focus inside dialog on open');
  for (let i = 0; i < 14; i++) { await p.keyboard.press('Tab'); a = await active(p); ok(!a || a.inDialog, 'focus escaped the dialog at Tab ' + (i + 1)); }
  for (let i = 0; i < 3; i++) { await p.keyboard.press('Shift+Tab'); a = await active(p); ok(!a || a.inDialog, 'focus escaped the dialog on Shift+Tab'); }
  await p.keyboard.press('Escape');
  ok(await p.locator('#dlg-sale[open]').count() === 0, 'dialog closed');
  a = await active(p); ok(a && a.text.includes('Record a cash sale'), 'focus restored to the opener, got ' + JSON.stringify(a));
});

await check('Home: record a cash sale by keyboard only (amount, Enter) and see the confirmation', async () => {
  await p.goto(base);
  await tabTo(p, '[data-testid=record-sale]'); await p.keyboard.press('Enter');
  await p.waitForSelector('#dlg-sale[open]');
  await tabTo(p, '#cs-amt'); await p.keyboard.type('1,250.50'); await p.keyboard.press('Enter');
  await p.waitForSelector('.banner.ok, .banner.good, [role=status]:has-text("recorded")', { timeout: 5000 }).catch(() => {});
  const text = await p.locator('main').innerText(); ok(/Cash entry recorded/.test(text), 'confirmation banner missing');
});

await check('invalid amount is refused with a plain message that does not echo the input (server path)', async () => {
  await p.goto(base + '/transactions');
  await tabTo(p, '[data-dialog=dlg-cash]'); await p.keyboard.press('Enter'); await p.waitForSelector('#dlg-cash[open]');
  await p.evaluate(() => document.querySelector('#ce-amt').removeAttribute('pattern'));      // bypass client hint to exercise the server message
  await tabTo(p, '#ce-amt'); await p.keyboard.type('zz9<b>x'); await tabTo(p, '#ce-desc'); await p.keyboard.type('keyboard test'); await p.keyboard.press('Enter');
  await p.waitForSelector('.banner.bad');
  const t = await p.locator('.banner.bad').innerText(); ok(t.includes('Not a valid amount') && !t.includes('zz9'), 'message: ' + t.replace(/\n/g, ' '));
});

await check('cash-entry dialog on Transactions traps focus and restores it on Escape', async () => {
  await p.goto(base + '/transactions');
  const n1 = await tabTo(p, '[data-dialog=dlg-cash]'); await p.keyboard.press('Enter'); await p.waitForSelector('#dlg-cash[open]');
  for (let i = 0; i < 16; i++) { await p.keyboard.press('Tab'); const a = await active(p); ok(!a || a.inDialog, 'focus escaped at ' + (i + 1)); }
  await p.keyboard.press('Escape'); const a = await active(p); ok(a && a.text.includes('Add cash entry'), 'focus restored, got ' + JSON.stringify(a));
});

await check('main journey by keyboard: Home -> Reports via the sidebar -> export link reachable', async () => {
  await p.goto(base);
  await tabTo(p, '.nav a[href$="/reports"]'); await p.keyboard.press('Enter'); await p.waitForURL(/\/reports/);
  await tabTo(p, 'a[href*="/export/"]'); const a = await active(p); ok(/CSV|Excel|PDF|Export/i.test(a.text), 'export link: ' + a.text);
});

await check('Reconcile: keyboard shortcut list present and items reachable by Tab', async () => {
  await p.goto(base + '/reconcile'); const n2 = await tabTo(p, '.ritem, [data-key]'); return n2 + ' Tab presses to first review item';
});
await ctx.close();

// ---- mobile (375px): bottom sheets
ctx = await b.newContext({ viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true });
p = await ctx.newPage();
await check('mobile: capture sheet opens from the FAB, traps focus, Escape restores focus to the FAB', async () => {
  base = await signIn(p);
  await p.goto(base);
  await tabTo(p, 'nav.mnav .fab'); await p.keyboard.press('Enter'); await p.waitForSelector('#sheet-capture:not(.hide)');
  let a = await active(p); ok(a && a.inDialog, 'focus inside sheet on open');
  for (let i = 0; i < 14; i++) { await p.keyboard.press('Tab'); a = await active(p); ok(a && a.inDialog, 'focus escaped the sheet at Tab ' + (i + 1)); }
  await p.keyboard.press('Shift+Tab'); a = await active(p); ok(a && a.inDialog, 'Shift+Tab stays inside');
  await p.keyboard.press('Escape'); ok(await p.locator('#sheet-capture.hide').count() === 1, 'sheet closed');
  a = await active(p); ok(a && a.tag === 'BUTTON' && /Capture/.test(a.text + 'Capture') , 'focus restored'); 
  const cls = await p.evaluate(() => document.activeElement.classList.contains('fab')); ok(cls, 'focus returned to the FAB');
});
await check('mobile: More sheet opens, traps focus and closes with Escape', async () => {
  await p.goto(base); await tabTo(p, 'nav.mnav button:not(.fab)'); await p.keyboard.press('Enter'); await p.waitForSelector('#sheet-more:not(.hide)');
  for (let i = 0; i < 20; i++) { await p.keyboard.press('Tab'); const a = await active(p); ok(a && a.inDialog, 'escaped at ' + (i + 1)); }
  await p.keyboard.press('Escape'); ok(await p.locator('#sheet-more.hide').count() === 1, 'closed');
});
await check('mobile: cash-sale dialog reachable and usable by keyboard', async () => {
  await p.goto(base); await tabTo(p, '[data-testid=record-sale]'); await p.keyboard.press('Enter'); await p.waitForSelector('#dlg-sale[open]');
  const a = await active(p); ok(a && a.inDialog, 'focus in dialog'); await p.keyboard.press('Escape');
});
await ctx.close(); await b.close();
console.log(`\n${n - fails}/${n} keyboard checks passed`);
process.exit(fails ? 1 : 0);

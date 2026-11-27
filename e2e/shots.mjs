// Real-app screenshots against the SEEDED demo database (owner@demo.bizledger.test). Output: docs/screenshots/
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { freshCode } from './totp.mjs';
const BASE = process.env.BASE || 'http://localhost:4341';
const out = path.join(path.dirname(fileURLToPath(import.meta.url)), '..', 'docs', 'screenshots');
fs.mkdirSync(out, { recursive: true });
const CHROME = process.env.CHROME || '/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const b = await chromium.launch({ executablePath: CHROME });
const errors = [];

async function session(vp, scheme, tag, shots) {
  const ctx = await b.newContext({ viewport: vp, deviceScaleFactor: 1, colorScheme: scheme, hasTouch: vp.width < 768, isMobile: vp.width < 768 });
  const p = await ctx.newPage();
  p.on('console', m => { if (m.type() === 'error') errors.push(`${tag}: ${m.text()}`); });
  await p.goto(BASE + '/login');
  if (tag.endsWith('light') ) await p.screenshot({ path: path.join(out, `${tag}-login.png`) });
  await p.fill('#email', 'owner@demo.bizledger.test'); await p.fill('#password', 'demo-password-123');
  await p.click('button:has-text("Sign in")'); await p.waitForURL(/mfa\/challenge/);
  if (tag.endsWith('light') && vp.width > 800) await p.screenshot({ path: path.join(out, `${tag}-mfa-challenge.png`) });
  await p.fill('#code', await freshCode('JBSWY3DPEHPK3PXP')); await p.click('button:has-text("Verify")'); await p.waitForURL(/businesses/);
  await p.click('a.biz-card'); await p.waitForURL(/\/b\/\d+/);
  const base = p.url().replace(/\/$/, '');
  for (const [name, fn] of shots(base)) { await fn(p); await p.waitForTimeout(150); await p.screenshot({ path: path.join(out, `${tag}-${name}.png`), fullPage: false }); }
  await ctx.close();
}
const desktop = base => [
  ['dashboard', p => p.goto(base)],
  ['reconcile', async p => { await p.goto(base + '/reconcile'); }],
  ['categorise', p => p.goto(base + '/categorise')],
  ['transactions', p => p.goto(base + '/transactions')],
  ['import', p => p.goto(base + '/import')],
  ['invoices', p => p.goto(base + '/invoices?status=overdue')],
  ['expenses', p => p.goto(base + '/expenses')],
  ['reports-cash-flow', p => p.goto(base + '/reports/cash-flow')],
  ['reports-income-expense', p => p.goto(base + '/reports/income-expense')],
  ['assistant-answer', async p => { await p.goto(base + '/assistant'); await p.click('button:has-text("Which customers owe me money?")'); await p.waitForSelector('[data-testid=answer]'); }],
  ['settings-periods', p => p.goto(base + '/settings/periods')],
  ['settings-audit', p => p.goto(base + '/settings/audit')],
  ['recurring', p => p.goto(base + '/recurring')],
  ['approvals', p => p.goto(base + '/approvals')],
];
const mobile = base => [
  ['dashboard', p => p.goto(base)],
  ['reconcile-list', p => p.goto(base + '/reconcile')],
  ['reconcile-detail', async p => { await p.goto(base + '/reconcile'); await p.locator('.ritem').first().click(); await p.waitForSelector('.has-sel'); }],
  ['categorise', p => p.goto(base + '/categorise')],
  ['invoices', p => p.goto(base + '/invoices')],
  ['transactions', p => p.goto(base + '/transactions')],
  ['capture-sheet', async p => { await p.goto(base); await p.click('nav.mnav .fab'); await p.waitForSelector('#sheet-capture:not(.hide)'); }],
  ['more-sheet', async p => { await p.goto(base); await p.click('nav.mnav button:has-text("More")'); await p.waitForSelector('#sheet-more:not(.hide)'); }],
  ['approvals', p => p.goto(base + '/approvals')],
  ['assistant', async p => { await p.goto(base + '/assistant'); await p.click('button:has-text("How much cash do I have available?")'); await p.waitForSelector('[data-testid=answer]'); }],
];
await session({ width: 1440, height: 900 }, 'light', 'desktop-light', desktop);
await session({ width: 1440, height: 900 }, 'dark', 'desktop-dark', desktop);
await session({ width: 390, height: 844 }, 'light', 'mobile-light', mobile);
await session({ width: 390, height: 844 }, 'dark', 'mobile-dark', mobile);
await b.close();
fs.writeFileSync(path.join(out, 'console-errors.json'), JSON.stringify(errors, null, 2));
console.log('done; console errors:', errors.length);

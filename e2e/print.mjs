// Print-style check: every report / statement / ledger page under print media. Needs the seeded demo DB.
// Asserts: navigation chrome hidden, synthetic-data notice still visible, no horizontal overflow, no clipped tables.
import { chromium } from 'playwright';
import fs from 'node:fs';
import { freshCode } from './totp.mjs';
const BASE = process.env.BASE || 'http://localhost:4341';
const OUT = process.env.SHOTS || '';
const b = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
const p = await (await b.newContext({ viewport: { width: 794, height: 1123 } })).newPage();
await p.goto(BASE + '/login'); await p.fill('#email', 'owner@demo.bizledger.test'); await p.fill('#password', 'demo-password-123');
await p.click('button:has-text("Sign in")'); await p.waitForURL(/mfa\/challenge/);
await p.fill('#code', await freshCode('JBSWY3DPEHPK3PXP')); await p.click('button:has-text("Verify")'); await p.waitForURL(/businesses/);
await p.click('a.biz-card'); await p.waitForURL(/\/b\/\d+/);
const base = p.url().replace(/\/$/, '').replace(BASE, '');
await p.goto(BASE + base + '/invoices'); const inv = await p.locator('a[href*="/invoices/"]').first().getAttribute('href');
await p.goto(BASE + base + '/invoices/' + inv.split('/invoices/')[1]); const stm = await p.locator('a[href*="/statement"]').first().getAttribute('href').catch(() => null);
const pages = ['/reports/cash-flow', '/reports/income-expense', '/reports/expense-breakdown', '/reports/outstanding', '/reports/monthly', '/transactions', '/invoices', '/expenses', '/settings/audit', '/recurring', inv.replace(BASE, ''), stm && stm.replace(BASE, '')].filter(Boolean).map(x => x.startsWith('/b/') ? x : base + x);
let fails = 0;
for (const u of pages) {
  await p.emulateMedia({ media: 'screen' }); await p.goto(BASE + u);
  await p.emulateMedia({ media: 'print' });
  const m = await p.evaluate(() => {
    const vis = s => [...document.querySelectorAll(s)].some(e => getComputedStyle(e).display !== 'none');
    const cw = document.documentElement.clientWidth;
    const clipped = [...document.querySelectorAll('.tbl-wrap')].filter(w => w.scrollWidth > w.clientWidth + 1 || getComputedStyle(w).overflowX !== 'visible').length;
    return { chrome: vis('.side, .top, .mtop, .mnav'), notice: vis('.sim'), hasNotice: !!document.querySelector('.sim'), overflow: document.documentElement.scrollWidth > cw + 1, clipped, bg: getComputedStyle(document.body).backgroundColor };
  });
  const bad = m.chrome || (m.hasNotice && !m.notice) || m.overflow || m.clipped;
  if (bad) fails++;
  console.log(bad ? 'FAIL' : 'PASS', u.replace(/\/b\/\d+/, '/b/N'), JSON.stringify(m));
  if (OUT) await p.screenshot({ path: `${OUT}/print-${u.replace(/[^a-z0-9]+/gi, '_')}.png`, fullPage: true });
}
await b.close(); process.exit(fails ? 1 : 0);

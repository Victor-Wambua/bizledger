// Page weight, request count and layout shift (CLS) per page, measured with Playwright on localhost.
// Throttling is NOT applied by default; set THROTTLE=1 for CDP-emulated slow 4G (emulated, not a real network). Needs the seeded demo DB.
import { chromium } from 'playwright';
import { freshCode } from './totp.mjs';
const BASE = process.env.BASE || 'http://localhost:4341';
const b = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
const ctx = await b.newContext({ viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true });
const p = await ctx.newPage();
await p.goto(BASE + '/login'); await p.fill('#email', 'owner@demo.bizledger.test'); await p.fill('#password', 'demo-password-123');
await p.click('button:has-text("Sign in")'); await p.waitForURL(/mfa\/challenge/);
await p.fill('#code', await freshCode('JBSWY3DPEHPK3PXP')); await p.click('button:has-text("Verify")'); await p.waitForURL(/businesses/);
await p.click('a.biz-card'); await p.waitForURL(/\/b\/\d+/); const base = p.url().replace(/\/$/, '').replace(BASE, '');
const cdp = await ctx.newCDPSession(p);
if (process.env.THROTTLE) await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 150, downloadThroughput: 1.6 * 1024 * 1024 / 8, uploadThroughput: 750 * 1024 / 8 });
const rows = [];
for (const u of ['', '/transactions', '/reconcile', '/categorise', '/import', '/invoices', '/expenses', '/reports/cash-flow', '/reports/income-expense', '/reports/monthly', '/assistant', '/settings/audit']) {
  let bytes = 0, reqs = 0; const sizes = [];
  const onResp = async r => { reqs++; try { const s = await r.request().sizes(); const t = s.responseBodySize + s.responseHeadersSize; bytes += t; sizes.push([r.url().split('/').pop().slice(0, 30), t]); } catch { /* ignore */ } };
  p.on('response', onResp);
  await p.addInitScript(() => { window.__cls = 0; new PerformanceObserver(l => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__cls += e.value; }).observe({ type: 'layout-shift', buffered: true }); });
  const t0 = Date.now(); await p.goto(BASE + base + u, { waitUntil: 'load' }); await p.waitForTimeout(400);
  const cls = await p.evaluate(() => window.__cls || 0); const ms = Date.now() - t0;
  p.off('response', onResp);
  rows.push({ page: u || '/', kb: +(bytes / 1024).toFixed(1), requests: reqs, cls: +cls.toFixed(4), ms, top: sizes.sort((a, c) => c[1] - a[1]).slice(0, 2).map(x => `${x[0]} ${(x[1] / 1024).toFixed(1)}kB`).join(', ') });
}
console.table(rows.sort((a, c) => c.kb - a.kb));
await b.close();

// Automated accessibility pass: axe-core over every reachable screen, per role, at 375px and 1280px, light and dark.
// Needs a running instance with the seeded demo DB (default http://localhost:4341). Fails on serious/critical violations.
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { freshCode } from './totp.mjs';

const require = createRequire(import.meta.url);
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const BASE = process.env.BASE || 'http://localhost:4341';
const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME = process.env.CHROME || undefined;
const SECRET = 'JBSWY3DPEHPK3PXP';
const roles = ['owner', 'accountant', 'bookkeeper', 'viewer'];
const viewports = [['375', { width: 375, height: 812 }], ['1280', { width: 1280, height: 800 }]];
const b = await chromium.launch(CHROME ? { executablePath: CHROME } : {});
const counts = { serious: 0, critical: 0, moderate: 0, minor: 0 };
const detail = new Map();
let pagesChecked = 0;

async function login(p, role) {
  await p.goto(BASE + '/login');
  await p.fill('#email', `${role}@demo.bizledger.test`); await p.fill('#password', 'demo-password-123');
  await p.click('button:has-text("Sign in")');
  await p.waitForURL(/mfa\/challenge|businesses/);
  if (p.url().includes('mfa/challenge')) { await p.fill('#code', await freshCode(SECRET)); await p.click('button:has-text("Verify")'); await p.waitForURL(/businesses/); }
  await p.click('a.biz-card'); await p.waitForURL(/\/b\/\d+/);
  return p.url().replace(/\/$/, '');
}
async function discover(p, base) {
  const first = async (url, sel) => { await p.goto(base + url); const h = await p.locator(sel).first().getAttribute('href').catch(() => null); return h && h.replace(BASE, ''); };
  const paths = ['', '/transactions', '/recurring', '/categorise', '/import', '/reconcile', '/approvals', '/invoices', '/expenses', '/assistant',
    '/reports/cash-flow', '/reports/income-expense', '/reports/expense-breakdown', '/reports/outstanding', '/reports/monthly',
    '/settings/business', '/settings/team', '/settings/periods', '/settings/audit', '/settings/rules', '/settings/tokens', '/settings/security', '/security/mfa'];
  const extra = [await first('/transactions', 'td.c-desc a'), await first('/invoices', 'a[href*="/invoices/"]'), await first('/import', 'a[href*="/import/batches/"]')];
  return [...new Set([...paths.map(x => (x.startsWith('/security') ? x : base.replace(BASE, '') + x)), ...extra.filter(Boolean)])];
}
for (const [vn, vp] of viewports) for (const scheme of ['light', 'dark']) for (const role of roles) {
  const ctx = await b.newContext({ viewport: vp, colorScheme: scheme });
  const p = await ctx.newPage();
  const base = await login(p, role);
  const urls = await discover(p, base);
  for (const u of urls) {
    const res = await p.goto(BASE + u);
    if (!res || res.status() >= 400) continue;
    await p.evaluate(axeSource);
    const r = await p.evaluate(() => window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] } }));
    pagesChecked++;
    for (const v of r.violations) {
      counts[v.impact] = (counts[v.impact] || 0) + v.nodes.length;
      const key = `${v.impact}|${v.id}|${u.replace(/\/\d+/g, '/N')}|${role}|${vn}|${scheme}`;
      detail.set(key, v.nodes.slice(0, 2).map(n => n.target.join(' ') + ' :: ' + (n.any[0]?.message || n.all[0]?.message || n.none[0]?.message || '')).join(' || '));
    }
  }
  await ctx.close();
}
await b.close();
const rows = [...detail.entries()].sort();
for (const [k, v] of rows) if (/^(serious|critical)/.test(k)) console.log(k, '=>', v.slice(0, 220));
const byRule = {}; for (const [k] of rows) { const [imp, id] = k.split('|'); byRule[`${imp} ${id}`] = (byRule[`${imp} ${id}`] || 0) + 1; }
console.log('pages scanned:', pagesChecked, 'violating nodes by impact:', JSON.stringify(counts), 'rule groups:', JSON.stringify(byRule));
fs.writeFileSync(path.join(here, 'axe-results.json'), JSON.stringify({ pagesChecked, counts, byRule }, null, 1));
process.exit(counts.serious + counts.critical > 0 ? 1 : 0);

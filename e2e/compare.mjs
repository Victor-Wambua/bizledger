// Builds side-by-side "design vs built" images: docs/screenshots/compare-*.png
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const CHROME = process.env.CHROME || '/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const pairs = [
  ['dashboard', 'desktop-light-dashboard', 'desktop-light-dashboard', 1440],
  ['reconcile', 'desktop-light-reconcile', 'desktop-light-reconcile', 1440],
  ['categorise', 'desktop-light-categorise', 'desktop-light-categorise', 1440],
  ['invoices', 'desktop-light-invoices', 'desktop-light-invoices', 1440],
  ['reports', 'desktop-light-reports', 'desktop-light-reports-income-expense', 1440],
  ['assistant', 'desktop-light-state-assistant-answer', 'desktop-light-assistant-answer', 1440],
  ['mobile-dashboard', 'mobile-light-dashboard', 'mobile-light-dashboard', 390],
  ['mobile-capture', 'mobile-light-state-capture-receipt', 'mobile-light-capture-sheet', 390],
];
const b = await chromium.launch({ executablePath: CHROME });
for (const [name, d, a, w] of pairs) {
  const dp = path.join(root, 'design/screenshots', d + '.png'), ap = path.join(root, 'docs/screenshots', a + '.png');
  if (!fs.existsSync(dp) || !fs.existsSync(ap)) { console.log('skip', name); continue; }
  const img = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
  const p = await b.newPage({ viewport: { width: w * 2 + 60, height: 400 } });
  await p.setContent(`<body style="margin:0;background:#888;font:600 14px system-ui;color:#fff"><div style="display:flex;gap:20px;padding:10px;align-items:flex-start"><div><div style="padding:4px">DESIGN (approved prototype)</div><img src="${img(dp)}" style="width:${w}px;display:block"></div><div><div style="padding:4px">BUILT (real application)</div><img src="${img(ap)}" style="width:${w}px;display:block"></div></div></body>`);
  await p.waitForTimeout(200);
  await p.screenshot({ path: path.join(root, 'docs/screenshots', `compare-${name}.png`), fullPage: true });
  await p.close();
}
await b.close();

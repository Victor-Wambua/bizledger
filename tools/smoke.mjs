import { chromium } from 'playwright';
const b = await chromium.launch({ executablePath: '/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing' });
const p = await b.newPage({ viewport: { width: 1440, height: 900 }});
const errs=[];p.on('console',m=>{if(m.type()==='error')errs.push(m.text())});p.on('pageerror',e=>errs.push('PAGEERR '+e.message));
for (const r of ['login','dashboard','reconcile','categorise','transactions','import','invoices','expenses','reports','assistant','settings']) { await p.goto('http://localhost:4340/prototype/#/'+r); await p.waitForTimeout(200); console.log(r, (await p.locator('h1').first().textContent()).slice(0,50)); }
console.log('errors',errs);
await b.close();

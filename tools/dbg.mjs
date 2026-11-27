import { chromium } from 'playwright';
const b = await chromium.launch({ executablePath: '/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing' });
const p=await b.newPage({viewport:{width:1440,height:900}});
await p.goto('http://localhost:4340/prototype/#/reconcile');await p.waitForTimeout(200);
await p.keyboard.press('j');await p.waitForTimeout(100);console.log(await p.evaluate(()=>BLAPP.S.sel));
await p.keyboard.press('a');await p.waitForTimeout(100);console.log(await p.evaluate(()=>JSON.stringify(BLAPP.S.rs)));
await b.close();

import { chromium } from 'playwright';
const [out='../design/screenshots', ...only]=process.argv.slice(2);
const exe='/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const b = await chromium.launch({ executablePath: exe });
const routes=['login','dashboard','reconcile','categorise','transactions','import','invoices','expenses','reports','assistant','settings'];
for (const [vn,w,h,mob] of [['desktop',1440,900,false],['mobile',390,844,true]]) for (const scheme of ['light','dark']) {
  const ctx=await b.newContext({viewport:{width:w,height:h},deviceScaleFactor:mob?2:1,colorScheme:scheme,isMobile:mob,hasTouch:mob});
  const p=await ctx.newPage();
  for (const r of routes){ if(only.length&&!only.includes(r))continue; await p.goto('http://localhost:4340/prototype/#/'+r); await p.waitForTimeout(250); await p.screenshot({path:`${out}/${vn}-${scheme}-${r}.png`,fullPage:false}); }
  await ctx.close();
}
await b.close();

import { chromium } from 'playwright';
const exe='/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const b=await chromium.launch({executablePath:exe});const O='../design/screenshots/';const U='http://localhost:4340/prototype/#/';
for(const [vn,w,h,m] of [['desktop',1440,900,false],['mobile',390,844,true]]){
 const ctx=await b.newContext({viewport:{width:w,height:h},deviceScaleFactor:m?2:1,isMobile:m,hasTouch:m});const p=await ctx.newPage();
 const s=async n=>{await p.waitForTimeout(250);await p.screenshot({path:`${O}${vn}-light-state-${n}.png`})};
 await p.goto(U+'reconcile');if(m)await p.click('.ritem');await s('recon-detail');
 await p.goto(U+'import');await p.click('[data-k=mpesa]');await s('import-mapping');
 await p.click('button[type=submit]');await p.waitForTimeout(300);await s('import-loading');await p.waitForSelector('text=Import finished');await s('import-result');
 await p.click('[data-act=imp-reset]');await p.click('[data-k=bankA]');await s('import-duplicate-error');
 await p.goto(U+'transactions');await p.locator('tbody tr[data-open]').first().click();await s('txn-detail');
 await p.goto(U+'invoices');await p.click('[data-act=new-inv]');await p.click('dialog button[type=submit]');await s('invoice-validation');await p.keyboard.press('Escape');
 await p.goto(U+'expenses');await p.click(m?'.fab':'main [data-act=capture]');await p.click('[data-act=snap]');await s('capture-receipt');
 await p.goto(U+'assistant');await p.click('[data-q="Which customers owe me money?"]');await p.locator('details.why summary').first().click();await s('assistant-answer');
 await p.goto(U+'settings');await p.click('[data-t=audit]');await s('audit-log');
 await p.click('[data-t=periods]');await p.click('[data-act=period][data-id="2026-10"]');await s('unlock-period');await p.keyboard.press('Escape');
 await p.click('[data-t=states]');await s('state-gallery');
 await p.goto(U+'dashboard');await p.evaluate(()=>{});await p.click(m?'.mtop [data-menu=biz]':'.top [data-menu=biz]');await p.click('[data-act=biz][data-i="1"]');await p.goto(U+'dashboard');await s('empty-business');
 await p.goto(U+'login');await s('login');await p.goto(U+'onboarding');await s('onboarding');
 if(m){await p.goto(U+'dashboard');await p.click('.mnav button:has-text("More")');await s('more-sheet');}
 await ctx.close();}
// dark samples of states
const ctx=await b.newContext({viewport:{width:1440,height:900},colorScheme:'dark'});const p=await ctx.newPage();
await p.goto(U+'reconcile');await p.waitForTimeout(250);await p.screenshot({path:O+'desktop-dark-state-recon-detail.png'});
await b.close();

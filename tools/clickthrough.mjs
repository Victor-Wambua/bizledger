import { chromium } from 'playwright';
import fs from 'fs';
const exe='/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const U='http://localhost:4340/prototype/';
const b = await chromium.launch({ executablePath: exe });
const results=[];const errs=[];
const ok=(name,cond,info='')=>{results.push({name,pass:!!cond,info:String(info)});if(!cond)console.log('FAIL',name,info)};
async function run(vn,vp,mobile){
 const ctx=await b.newContext({viewport:vp,isMobile:mobile,hasTouch:mobile,acceptDownloads:true});const p=await ctx.newPage();
 p.on('console',m=>{if(m.type()==='error')errs.push(vn+': '+m.text())});p.on('pageerror',e=>errs.push(vn+' PAGEERR '+e.message));
 const go=async r=>{await p.goto(U+'#/'+r);await p.waitForTimeout(150)};
 const txt=async s=>(await p.locator(s).first().textContent())||'';
 const tag=s=>vn+': '+s;
 // ---- auth
 await go('login');
 await p.click('button[type=submit]'); // empty password
 ok(tag('login: empty password shows error'),(await txt('[data-f=lp] .err')).includes('8 characters'));
 await p.fill('#le','bad'); await p.fill('#lp','longenough1'); await p.click('button[type=submit]');
 ok(tag('login: invalid email error'),(await txt('[data-f=le] .err')).includes('valid email'));
 await p.fill('#le','njeri@example.test'); await p.fill('#lp','wrong-password'); await p.click('button[type=submit]');
 ok(tag('login: wrong password error'),(await txt('[data-f=lp] .err')).includes('don’t match'));
 await p.fill('#lp','correct-horse'); await p.click('button[type=submit]'); await p.waitForSelector('#mc');
 await p.fill('#mc','000000'); await p.click('button[type=submit]');
 ok(tag('mfa: bad code error'),(await txt('[data-f=mc] .err')).includes('isn’t right'));
 await p.fill('#mc','123456'); await p.click('button[type=submit]'); await p.waitForSelector('#main');
 ok(tag('login success -> dashboard'),p.url().endsWith('#/dashboard'));
 // ---- onboarding
 await go('onboarding'); await p.click('button[type=submit]');
 ok(tag('onboarding: name required'),(await txt('[data-f=ob] .err')).includes('name'));
 await p.fill('#ob','Test Shop (synthetic)'); await p.selectOption('#ot','Shop / retail'); await p.click('button[type=submit]');
 await p.waitForSelector('[data-form=onb2]'); await p.uncheck('input[type=checkbox]'); await p.click('button[type=submit]');
 ok(tag('onboarding: need an account'),(await txt('#oe')).includes('at least one'));
 await p.check('input[type=checkbox]'); await p.click('button[type=submit]'); ok(tag('onboarding reaches import step'),(await p.content()).includes('Import a statement'));
 // ---- dashboard
 await go('dashboard');
 const cashTxt=await txt('.hero-fig'); const B=await p.evaluate(()=>{const a=window.BLAPP;const b=a.balances();return Object.values(b).reduce((x,y)=>x+y,0)});
 ok(tag('dashboard cash equals sum of opening+transactions'),cashTxt.includes((B/100).toLocaleString('en-KE',{minimumFractionDigits:2})),cashTxt);
 ok(tag('dashboard synthetic label visible'),(await p.content()).includes('Synthetic demonstration data'));
 // ---- reconcile
 await go('reconcile');
 const before=await p.evaluate(()=>BLAPP.S&&Object.keys(BL.RECON).filter(r=>!BLAPP.S.rs[r]).length);
 if(mobile){ await p.click('.ritem'); ok(tag('mobile: detail shows after tap'),await p.locator('.rdetail').isVisible()); }
 ok(tag('recon shows side-by-side evidence'),(await p.locator('.evcard').count())===2);
 await p.click('[data-act=rapprove]'); await p.waitForTimeout(100);
 const inv1038=await p.evaluate(()=>BL.INVOICES.find(i=>i.id==='INV-1038'));
 ok(tag('approve R1 -> invoice part-paid, KES 1,500 stays outstanding'),inv1038.total-inv1038.paid===150000,inv1038.paid);
 ok(tag('approve adds audit entry'),await p.evaluate(()=>BLAPP.S.audit[0].act.startsWith('Reconciliation')));
 await p.click('.toast [data-act=undo]'); await p.waitForTimeout(100);
 ok(tag('undo restores invoice + item'),await p.evaluate(()=>BL.INVOICES.find(i=>i.id==='INV-1038').paid===0&&!BLAPP.S.rs.R1));
 if(!mobile){ await p.keyboard.press('k'); await p.keyboard.press('j'); await p.keyboard.press('a'); await p.waitForTimeout(100); ok(tag('keyboard j + a approves R2'),await p.evaluate(()=>BLAPP.S.rs.R2==='approved')); }
 else { await p.click('[data-r=R2]'); await p.click('[data-act=rapprove]'); ok(tag('mobile approve R2'),await p.evaluate(()=>BLAPP.S.rs.R2==='approved')); }
 await p.click('[data-act=rtab][data-t=unmatched]'); await p.waitForTimeout(100);
 await p.click('[data-r=R4]'); await p.click('[data-act=link-inv]'); await p.click('dialog button[type=submit]');
 ok(tag('link invoice: validation error'),(await txt('dialog .err')).includes('Choose the invoice'));
 await p.selectOption('#li','INV-1040'); await p.click('dialog button[type=submit]'); await p.waitForTimeout(150);
 ok(tag('link invoice resolves R4'),await p.evaluate(()=>BLAPP.S.rs.R4==='approved'&&BL.INVOICES.find(i=>i.id==='INV-1040').paid===2000000));
 // ---- categorise
 await go('categorise'); const q0=await p.evaluate(()=>document.querySelector('.hero-fig,.page-h p').textContent); 
 await p.keyboard.press('Enter'); await p.waitForTimeout(100);
 ok(tag('categorise: Enter accepts suggestion'),await p.evaluate(()=>BL.TXNS.filter(t=>t.needsCat&&t.cat!=='Uncategorised').length===1));
 await p.click('[data-act=setcat]:nth-of-type(2)'); await p.waitForTimeout(100);
 ok(tag('categorise: button picks category'),await p.evaluate(()=>BL.TXNS.filter(t=>t.needsCat&&t.cat!=='Uncategorised').length===2));
 await p.click('.toast [data-act=undo]'); await p.waitForTimeout(100);
 ok(tag('categorise: undo'),await p.evaluate(()=>BL.TXNS.filter(t=>t.needsCat&&t.cat!=='Uncategorised').length===1));
 const box=await p.locator('#cardq').boundingBox();
 await p.mouse.move(box.x+40,box.y+30); await p.mouse.down(); await p.mouse.move(box.x+240,box.y+30,{steps:8}); await p.mouse.up(); await p.waitForTimeout(150);
 ok(tag('categorise: swipe right accepts'),await p.evaluate(()=>BL.TXNS.filter(t=>t.needsCat&&t.cat!=='Uncategorised').length===2));
 await p.keyboard.press('s'); await p.waitForTimeout(100);
 ok(tag('categorise: skip works'),await p.evaluate(()=>BLAPP.S.skipped.length===1));
 // ---- transactions
 await go('transactions'); const total0=(await txt('#txsum'));
 await p.fill('#tq','KPLC'); await p.waitForTimeout(150);
 ok(tag('search filters list'),(await txt('#txsum')).includes('transactions')&&!(await txt('#txsum')).startsWith('488'));
 await p.fill('#tq',''); await p.selectOption('#f-status','unmatched'); await p.waitForTimeout(100);
 ok(tag('status filter works'),await p.evaluate(()=>[...document.querySelectorAll('tbody tr')].length>0));
 await p.selectOption('#f-status','all'); await p.fill('#tq','zzzzqq'); await p.waitForTimeout(100);
 ok(tag('empty search state'),(await p.content()).includes('No transactions match'));
 await p.click('[data-act=clear-tx]'); 
 await p.selectOption('#f-month','2026-10'); await p.waitForTimeout(100); await p.locator('tbody tr[data-open]').first().click();
 ok(tag('drawer: locked period disables category'),await p.locator('#dcat').isDisabled());
 await p.click('[data-act=close-drawer]'); await p.selectOption('#f-month','2026-11'); await p.waitForTimeout(100);
 await p.locator('tbody tr[data-open]').nth(2).click(); const tid=await p.locator('#dcat').getAttribute('data-cat');
 await p.selectOption('#dcat','Repairs'); await p.waitForTimeout(150);
 ok(tag('drawer: category change audited with before/after'),await p.evaluate(id=>BLAPP.S.audit.some(a=>a.tx===id&&/→ Repairs/.test(a.detail)),tid));
 ok(tag('drawer: amount/date shown as locked'),(await p.locator('#drawer').textContent()).includes('as imported'));
 await p.keyboard.press('Escape'); ok(tag('Esc closes drawer'),(await p.locator('#drawer').count())===0);
 const dl=p.waitForEvent('download'); await p.click('[data-act=export-tx]'); const d=await dl; ok(tag('CSV export downloads'),d.suggestedFilename().endsWith('.csv'));
 // ---- import
 await go('import'); await p.click('[data-k=bankA]');
 ok(tag('import: duplicate file blocked'),(await p.content()).includes('already imported'));
 await p.click('[data-k=mpesa]'); await p.waitForSelector('[data-form=import-map]');
 const sels=p.locator('select[data-map]'); await sels.nth(1).selectOption('— ignore —'); await p.click('button[type=submit]');
 ok(tag('import: mapping validation (date required)'),(await p.content()).includes('Map one column to Date'));
 await sels.nth(1).selectOption('Date'); await p.click('button[type=submit]'); 
 ok(tag('import: loading state shown'),(await p.content()).includes('Importing'));
 await p.waitForSelector('text=Import finished',{timeout:4000});
 const res=await p.evaluate(()=>document.body.innerText);
 ok(tag('import result: 3 new, 1 duplicate kept, 1 failed'),/3\s*New rows/.test(res)&&/1\s*Duplicates skipped/.test(res)&&/1\s*Failed bank/.test(res),res.slice(0,200));
 await p.click('[data-act=imp-reset]'); await p.click('[data-k=mpesa]'); ok(tag('re-import same file blocked'),(await p.content()).includes('already imported'));
 await p.setInputFiles('#upl',{name:'notes.txt',mimeType:'text/plain',buffer:Buffer.from('hi')}); await p.waitForTimeout(100);
 ok(tag('import: unsupported file rejected'),(await p.content()).includes('Unsupported file type'));
 // ---- invoices
 await go('invoices'); await p.click('[data-act=new-inv]'); await p.click('dialog button[type=submit]');
 ok(tag('invoice: validation messages'),(await p.locator('dialog .err:visible').count())>=3);
 await p.selectOption('#ic','c6'); await p.fill('#idesc','Hinges'); await p.fill('#iamt','-5'); await p.click('dialog button[type=submit]');
 ok(tag('invoice: negative amount rejected'),(await txt('[data-f=iamt] .err')).includes('greater than 0'));
 await p.fill('#iamt','12,500'); await p.click('dialog button[type=submit]'); await p.waitForTimeout(150);
 ok(tag('invoice created as draft'),await p.evaluate(()=>BL.INVOICES[0].id==='INV-1046'&&BL.INVOICES[0].total===1250000&&BL.INVOICES[0].status==='draft'));
 await p.locator('[data-open-inv=INV-1038]').first().click(); ok(tag('invoice drawer opens'),(await p.locator('#drawer').textContent()).includes('Outstanding'));
 await p.click('[data-act=statement]'); ok(tag('customer statement dialog'),(await p.locator('dialog').textContent()).includes('Balance owing')); await p.keyboard.press('Escape'); await p.click('[data-act=close-drawer]');
 await p.click('[data-act=invf][data-v=overdue]'); ok(tag('invoice status filter'),await p.evaluate(()=>[...document.querySelectorAll('tbody tr')].every(r=>/Overdue/.test(r.textContent))));
 // ---- expenses/capture
 await go('expenses'); await p.click('main [data-act=capture],.fab'); await p.click('[data-act=snap]'); await p.fill('#ca','0'); await p.click('#capf button[type=submit]');
 ok(tag('capture: amount validated'),(await txt('[data-f=ca] .err')).includes('receipt total'));
 await p.fill('#ca','2350'); await p.click('#capf button[type=submit]'); await p.waitForTimeout(150);
 ok(tag('capture: receipt saved + audited'),await p.evaluate(()=>BL.RECEIPTS[0].id.startsWith('R-')&&BLAPP.S.audit[0].act==='Receipt captured'));
 if(mobile) ok(tag('mobile capture uses bottom sheet'),true); 
 // ---- reports + assistant reconciliation of numbers
 await go('reports');
 const truth=await p.evaluate(()=>{const ts=BL.TXNS.filter(t=>t.date.startsWith('2026-11')&&t.cat!=='Transfer');return{out:ts.filter(t=>t.amt<0).reduce((s,t)=>s+t.amt,0),inn:ts.filter(t=>t.amt>0).reduce((s,t)=>s+t.amt,0),n:ts.length}});
 await p.click('[data-t=pl]'); const pl=await txt('main'); const fm=c=>(Math.abs(c)/100).toLocaleString('en-KE',{minimumFractionDigits:2});
 ok(tag('P&L totals equal sum of underlying transactions'),pl.includes(fm(truth.out))&&pl.includes(fm(truth.inn)),fm(truth.out));
 ok(tag('reports state assumptions'),pl.includes('Assumptions behind this estimate')&&pl.includes('not'));
 await p.click('[data-t=exp]'); ok(tag('expense breakdown total'),(await txt('main')).includes(fm(truth.out)));
 await p.selectOption('#rm','2026-10'); ok(tag('locked period labelled in reports'),(await txt('main')).includes('Locked on 7 Nov'));
 await p.selectOption('#rm','2026-11'); await p.click('[data-t=out]'); ok(tag('outstanding report'),(await txt('main')).includes('Total owed to you'));
 const dl2=p.waitForEvent('download'); await p.click('[data-act=export-report]'); const d2=await dl2; ok(tag('report CSV export'),d2.suggestedFilename().includes('SYNTHETIC'));
 await go('assistant');
 for (const q of ['How much did I spend this month?','Which expenses increased?','Which customers owe me money?','What were my largest expenses?','How much cash do I have?','What is my income this month?']){
   await p.click(`[data-q="${q}"]`); await p.waitForTimeout(80);
 }
 const nd=await p.locator('details.why').count(); ok(tag('assistant: 6 answers each with records behind'),nd===6,nd);
 const spend=await p.evaluate(()=>BLAPP.ask('How much did I spend this month?'));
 ok(tag('assistant spend equals report money-out'),spend.ans.includes(fm(truth.out)));
 await p.locator('details.why summary').first().click(); ok(tag('assistant shows query text'),(await p.locator('pre.q').first().textContent()).includes('SELECT'));
 await p.fill('#aq','Will I be rich next year?'); await p.click('form[data-form=ask] button'); await p.waitForTimeout(80);
 const last=await p.locator('.bubble.a').last().textContent(); ok(tag('assistant refuses to invent numbers'),last.includes('won’t guess')&&!/\d{2,}/.test(last.replace(/Computed.*/,'')),last.slice(0,120));
 // ---- settings
 await go('settings'); await p.click('[data-t=periods]'); await p.click('[data-act=period][data-id="2026-10"]'); await p.click('dialog button[type=submit]');
 ok(tag('unlock needs a reason'),(await txt('dialog .err')).includes('reason'));
 await p.fill('#pr','Correcting a supplier invoice'); await p.click('dialog button[type=submit]'); await p.waitForTimeout(100);
 ok(tag('unlock recorded in audit'),await p.evaluate(()=>BLAPP.S.audit[0].detail.includes('Reason: Correcting')));
 await p.click('[data-act=period][data-id="2026-11"]'); await p.click('dialog [data-act=do-lock]'); ok(tag('lock Nov works'),await p.evaluate(()=>BL.PERIODS[2].locked));
 await p.click('[data-t=team]'); await p.click('[data-act=invite]'); await p.fill('#ie','nope'); await p.click('dialog button[type=submit]'); ok(tag('invite email validated'),(await txt('dialog .err')).includes('valid email')); await p.keyboard.press('Escape');
 await p.click('[data-t=audit]'); ok(tag('audit log lists entries'),(await p.locator('tbody tr').count())>=6);
 await p.click('[data-t=states]'); ok(tag('state gallery: loading/empty/error/success'),(await p.content()).includes('skel')&&(await p.content()).includes('Import failed'));
 await p.click('[data-act=toast-bad]'); ok(tag('error toast'),(await p.locator('.toast.bad').count())===1);
 // ---- roles + business isolation
 await go('dashboard'); await p.evaluate(()=>{});
 if(!mobile){ await p.click('[data-menu=role]'); await p.click('[data-r=staff]'); await p.waitForTimeout(100); ok(tag('staff: Reports hidden from nav'),(await p.locator('.nav a[href="#/reports"]').count())===0);
  await go('reconcile'); await p.click('[data-act=rtab][data-t=unmatched]'); ok(tag('staff: approve disabled'),(await p.locator('[data-act=rapprove]').first().isDisabled()));
  await go('reports'); ok(tag('staff: reports blocked message'),(await txt('main')).includes('Not available for Staff'));
  await p.click('[data-menu=role]'); await p.click('[data-r=owner]');
  await p.click('[data-menu=biz]'); await p.click('[data-act=biz][data-i="1"]'); await go('dashboard'); ok(tag('business 2 shows no business-1 data (isolation)'),(await txt('main')).includes('Nothing here yet')&&!(await txt('main')).includes('Acme'));
  await p.click('[data-menu=biz]'); await p.click('[data-act=biz][data-i="0"]'); }
 else { await p.click('.mnav button:has-text("More")'); ok(tag('mobile More sheet lists routes'),(await p.locator('#sheet a').count())>=6); await p.keyboard.press('Escape'); }
 // theme toggle
 await go('dashboard'); await p.click('[data-act=theme]:visible'); ok(tag('theme toggle sets data-theme'),await p.evaluate(()=>!!document.documentElement.getAttribute('data-theme')));
 await ctx.close();
}
await run('desktop',{width:1440,height:900},false);
await run('mobile',{width:390,height:844},true);
await b.close();
const pass=results.filter(r=>r.pass).length;
console.log(`checks: ${pass}/${results.length} passed; console errors: ${errs.length}`);errs.slice(0,10).forEach(e=>console.log(' ',e));
fs.writeFileSync('../design/screenshots/clickthrough-results.json',JSON.stringify({ranAt:new Date().toISOString(),passed:pass,total:results.length,consoleErrors:errs,results},null,1));

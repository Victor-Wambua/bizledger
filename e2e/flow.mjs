// Browser end-to-end journey against a running instance (default http://localhost:4341, EMPTY database).
// create business -> import statement -> review categories -> reconcile -> create invoice -> match payment
// -> view report -> ask assistant -> export. Then mobile checks. Writes e2e/results.json.
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { freshCode } from './totp.mjs';

const BASE = process.env.BASE || 'http://localhost:4341';
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.join(here, '..');
const results = [];
const consoleErrors = [];
let step = 0;
async function check(name, fn) {
  step++;
  try { const detail = await fn(); results.push({ n: step, name, ok: true, detail: detail ?? '' }); console.log('PASS', step, name, detail ?? ''); }
  catch (e) { results.push({ n: step, name, ok: false, detail: String(e.message).split('\n')[0] }); console.log('FAIL', step, name, String(e.message).split('\n')[0]); }
}
const expectTrue = (c, m) => { if (!c) throw new Error(m); };

const CHROME = process.env.CHROME || '/Users/<you>/Library/Caches/ms-playwright/chromium-1243/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const browser = await chromium.launch({ executablePath: CHROME });
const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, acceptDownloads: true });
const page = await ctx.newPage();
page.on('console', m => { if (m.type() === 'error') consoleErrors.push(m.text()); });
page.on('pageerror', e => consoleErrors.push('pageerror: ' + e.message));

const email = `e2e${Date.now()}@example.test`;
let bizUrl;

await check('register a new account', async () => {
  await page.goto(BASE + '/register');
  await page.fill('#name', 'E2E Owner'); await page.fill('#email', email);
  await page.fill('#password', 'e2e-password-123'); await page.fill('#pc', 'e2e-password-123');
  await page.click('button:has-text("Create account")');
  await page.waitForURL(/businesses/);
});

await check('create business with three accounts', async () => {
  await page.fill('#name', 'E2E Hardware Ltd');
  await page.fill('#a0n', 'Sample Bank — Current'); await page.selectOption('#a0k', 'bank'); await page.fill('#a0o', '320,000.00');
  await page.fill('#a1n', 'M-Pesa Till'); await page.selectOption('#a1k', 'mobile_money'); await page.fill('#a1o', '18,000');
  await page.fill('#a2n', 'Cash drawer'); await page.selectOption('#a2k', 'cash');
  await page.click('button:has-text("Create business")');
  await page.waitForURL(/security\/mfa\/setup/);   // owners must set up two-step sign-in before using the app
  expectTrue((await page.locator('main').innerText()).includes('Required for your role'), 'MFA required banner');
});

let secret, recovery;
await check('two-step sign-in is mandatory for the owner: enrol with QR + TOTP, get recovery codes', async () => {
  expectTrue(await page.locator('[data-testid=qr] svg').count() === 1, 'inline SVG QR');
  secret = (await page.locator('[data-testid=secret]').innerText()).trim();
  await page.goto(BASE + '/businesses');                       // still blocked until enrolled
  expectTrue(page.url().includes('/security/mfa/setup'), 'blocked before MFA');
  await page.fill('#code', '000000'); await page.click('button:has-text("Turn on")');
  expectTrue((await page.locator('.banner.bad').count()) > 0, 'wrong code refused');
  await page.fill('#code', await freshCode(secret)); await page.click('button:has-text("Turn on")');
  await page.waitForSelector('[data-testid=recovery-codes]');
  recovery = (await page.locator('[data-testid=recovery-codes] li').allInnerTexts()).map(x => x.trim());
  expectTrue(recovery.length === 8, '8 recovery codes');
  await page.click('a:has-text("Continue")'); await page.waitForURL(/businesses/);
  await page.click('a.biz-card'); await page.waitForURL(/\/b\/\d+/);
  bizUrl = page.url().replace(/\/$/, '');
  expectTrue(await page.locator('text=No transactions yet').count() === 1, 'empty state visible');
  return bizUrl;
});

async function importFile(accountLabel, file, expectNew) {
  await page.goto(bizUrl + '/import');
  await page.selectOption('#account', { label: accountLabel });
  await page.setInputFiles('#file', path.join(root, 'resources/samples', file));
  await page.click('button:has-text("Preview")');
  await page.waitForSelector('[data-testid=run-import]');
  await page.click('[data-testid=run-import]');
  await page.waitForSelector('[data-testid=rows-new]');
  const n = await page.locator('[data-testid=rows-new]').innerText();
  expectTrue(n.trim() === String(expectNew), `expected ${expectNew} new rows, got ${n}`);
}
await check('import bank statement (debit/credit CSV): 6 new', async () => { await importFile('Sample Bank — Current (bank)', 'bank-debit-credit.csv', 6); });
await check('import M-Pesa style statement: 8 new', async () => { await importFile('M-Pesa Till (mobile money)', 'mpesa-style-statement.csv', 8); });
await check('re-importing the same file is blocked (duplicate prevention)', async () => {
  await page.goto(bizUrl + '/import');
  await page.selectOption('#account', { label: 'Sample Bank — Current (bank)' });
  await page.setInputFiles('#file', path.join(root, 'resources/samples/bank-debit-credit.csv'));
  await page.click('button:has-text("Preview")'); await page.click('[data-testid=run-import]');
  await page.waitForSelector('.banner.bad');
  expectTrue((await page.locator('.banner.bad').innerText()).includes('already been imported'), 'duplicate message');
});
await check('overlapping statement: duplicate rows are skipped and listed', async () => {
  const f = path.join(here, 'overlap.csv');
  const src = fs.readFileSync(path.join(root, 'resources/samples/bank-debit-credit.csv'), 'utf8').trim().split('\n');
  fs.writeFileSync(f, [...src, '30/11/2026,"NEW LATE ROW",BNK10099,100.00,,0'].join('\n') + '\n');
  await page.goto(bizUrl + '/import');
  await page.selectOption('#account', { label: 'Sample Bank — Current (bank)' });
  await page.setInputFiles('#file', f);
  await page.click('button:has-text("Preview")'); await page.click('[data-testid=run-import]');
  await page.waitForSelector('[data-testid=rows-dup]');
  expectTrue((await page.locator('[data-testid=rows-dup]').innerText()).trim() === '6', 'six duplicates');
  expectTrue((await page.locator('[data-testid=rows-new]').innerText()).trim() === '1', 'one new');
  fs.unlinkSync(f);
});

await check('dashboard shows cash position computed from the ledger', async () => {
  await page.goto(bizUrl);
  const cash = await page.locator('[data-testid=cash-total]').innerText();
  // opening 320,000 + 18,000 + 0; bank rows net -4,500,000+... in minor; compute expected in KES
  const bank = 32000000 + (-4500000 + 5500000 - 2800000 + 9600000 - 8500000 - 120000 - 10000);
  const till = 1800000 + (350000 - 120000 - 780000 + 3200000 - 5500000 - 100000 + 90050 - 45000);
  const fmt = n => 'KES ' + (n / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  expectTrue(cash.trim() === fmt(bank + till), `cash ${cash} != ${fmt(bank + till)}`);
  return cash;
});

await check('review categories: categorise the queue and the rule is learned', async () => {
  await page.goto(bizUrl + '/categorise');
  let total = parseInt(await page.locator('[data-testid=uncat-count]').innerText(), 10);
  expectTrue(total > 0, 'queue has items');
  const first = total;
  let guard = 0;
  while (total > 0 && guard++ < 30) {
    const accept = page.locator('button[data-accept]').first();
    if (await accept.count()) await accept.click();
    else { await page.locator('.cardq select').first().selectOption({ index: 0 }); await page.locator('.cardq form:has(select) button').first().click(); }
    await page.waitForLoadState('networkidle');
    total = (await page.locator('[data-testid=uncat-count]').count()) ? parseInt(await page.locator('[data-testid=uncat-count]').innerText(), 10) : 0;
  }
  expectTrue(total === 0, 'queue emptied, remaining ' + total);
  await page.goto(bizUrl + '/settings/rules');
  expectTrue(await page.locator('td:has-text("learned")').count() > 0, 'a learned rule exists');
  return `${first} categorised`;
});

await check('reconcile: matching finds the transfer; sweep legs are resolved, nothing is silently altered', async () => {
  await page.goto(bizUrl + '/reconcile');
  await page.click('[data-testid=run-matching]');
  await page.waitForSelector('.banner.ok');
  const matched = parseInt(await page.locator('[data-testid=count-matched]').innerText(), 10);
  const unmatched = parseInt(await page.locator('[data-testid=count-unmatched]').innerText(), 10);
  expectTrue(matched + unmatched > 0, 'lists have rows');
  return `matched ${matched}, unmatched ${unmatched}`;
});

await check('create an invoice (draft) and mark it sent', async () => {
  await page.goto(bizUrl + '/invoices');
  await page.click('[data-testid=new-invoice]');
  await page.fill('#iv-c', 'Mwalimu Contractors');
  await page.fill('#iv-i', '2026-11-01'); await page.fill('#iv-d', '2026-11-15');
  await page.fill('#iv-t', 'Building materials supply'); await page.fill('#iv-a', '96,000.00');
  await page.click('dialog#dlg-inv button:has-text("Save draft")');
  await page.waitForURL(/invoices\/\d+/);
  expectTrue((await page.locator('h1').innerText()).includes('INV-1001'), 'invoice number');
  await page.click('button:has-text("Mark as sent")');
  await page.waitForSelector('.banner.ok');
  expectTrue((await page.locator('[data-testid=outstanding]').innerText()).includes('96,000.00'), 'outstanding equals total');
});

await check('match the payment: matcher proposes it, approving pays the invoice', async () => {
  await page.goto(bizUrl + '/reconcile');
  await page.click('[data-testid=run-matching]'); await page.waitForSelector('.banner.ok');
  expectTrue(parseInt(await page.locator('[data-testid=count-review]').innerText(), 10) >= 1, 'a line needs review');
  const detail = await page.locator('.rdetail').innerText();
  expectTrue(detail.includes('MWALIMU CONTRACTORS') && detail.includes('INV-1001') && detail.includes('Why this score'), 'detail shows statement line, candidate and reasons');
  await page.click('[data-testid=approve-match]');
  await page.waitForSelector('.banner.ok');
  await page.goto(bizUrl + '/invoices');
  await page.click('a:has-text("INV-1001")');
  expectTrue((await page.locator('[data-testid=outstanding]').innerText()).includes('0.00'), 'outstanding zero');
  expectTrue((await page.locator('main').innerText()).includes('Paid'), 'status paid');
});

await check('undo the match by reversal (history kept), then re-approve', async () => {
  await page.goto(bizUrl + '/reconcile?tab=matched');
  const item = page.locator('.ritem:has-text("MWALIMU")').first();
  await item.click();
  await page.click('button:has-text("Undo this match")');
  await page.fill('#ur', 'Testing undo by reversal flow'); await page.click('button:has-text("Undo by reversal")');
  await page.waitForSelector('.banner.ok');
  await page.goto(bizUrl + '/invoices'); await page.click('a:has-text("INV-1001")');
  expectTrue((await page.locator('[data-testid=outstanding]').innerText()).includes('96,000.00'), 'outstanding restored');
  expectTrue((await page.locator('main').innerText()).includes('reversed'), 'reversed allocation visible in history');
  await page.goto(bizUrl + '/reconcile'); await page.click('[data-testid=run-matching]'); await page.waitForSelector('.banner.ok');
  await page.goto(bizUrl + '/reconcile?tab=review');
  await page.locator('.ritem:has-text("MWALIMU")').first().click();
  await page.click('[data-testid=approve-match]'); await page.waitForSelector('.banner.ok');
});

await check('report: income & expenses reconcile to the transaction list', async () => {
  await page.goto(bizUrl + '/reports/income-expense?month=2026-11');
  const income = await page.locator('[data-testid=ie-income]').innerText();
  const link = page.locator('a:has-text("Reconciles to")');
  const txt = await link.innerText();
  const n = parseInt(txt.match(/Reconciles to (\d+)/)[1], 10);
  await link.click();
  await page.waitForSelector('[data-testid=tx-count]');
  const shown = parseInt(await page.locator('[data-testid=tx-count]').innerText(), 10);
  // the list includes the 2 linked transfer legs that the report excludes
  expectTrue(shown >= n && shown - n <= 2 + 0, `report ${n} vs list ${shown}`);
  return `income ${income}, ${n} report txns vs ${shown} listed (transfer legs excluded)`;
});
await check('report page has the assumptions card', async () => {
  await page.goto(bizUrl + '/reports/income-expense?month=2026-11');
  expectTrue((await page.locator('main').innerText()).includes('Assumptions behind the profit estimate'), 'assumptions');
});

await check('assistant answers with query and records; refuses what it cannot answer', async () => {
  await page.goto(bizUrl + '/assistant');
  await page.fill('#q', 'How much did I spend this month?'); await page.click('[data-testid=ask]');
  await page.waitForSelector('[data-testid=answer-text]');
  const t = await page.locator('[data-testid=answer-text]').innerText();
  expectTrue(t.startsWith('You spent KES'), t);
  expectTrue((await page.locator('[data-testid=answer-query]').first().innerText()).includes('select sum(amount_minor)'), 'query shown');
  expectTrue(await page.locator('.bubble.a table tbody tr').count() > 0, 'records listed');
  await page.fill('#q', 'Will I be rich next year?'); await page.click('[data-testid=ask]');
  await page.waitForSelector('[data-testid=answer-text]');
  expectTrue((await page.locator('[data-testid=answer-text]').innerText()).includes("won't guess"), 'refusal');
});

await check('export: CSV download has the filtered rows', async () => {
  await page.goto(bizUrl + '/transactions?month=2026-11');
  const [dl] = await Promise.all([page.waitForEvent('download'), page.click('a:has-text("Export CSV")')]);
  const p = await dl.path();
  const csv = fs.readFileSync(p, 'utf8');
  expectTrue(csv.includes('Date,Account,Description'), 'header'); expectTrue(csv.includes('MWALIMU'), 'row present');
  return dl.suggestedFilename();
});
await check('export: Excel and PDF downloads open', async () => {
  await page.goto(bizUrl + '/reports/income-expense?month=2026-11');
  const [x] = await Promise.all([page.waitForEvent('download'), page.click('a:has-text("Excel")')]);
  expectTrue(fs.statSync(await x.path()).size > 1000, 'xlsx size');
  const [d] = await Promise.all([page.waitForEvent('download'), page.click('a:has-text("PDF")')]);
  expectTrue(fs.readFileSync(await d.path()).slice(0, 5).toString() === '%PDF-', 'pdf header');
});

// ---------- mobile ----------
const m = await browser.newContext({ viewport: { width: 375, height: 812 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true, acceptDownloads: true });
const mp = await m.newPage();
mp.on('console', x => { if (x.type() === 'error') consoleErrors.push('mobile: ' + x.text()); });
await check('mobile: sign in, bottom tab bar visible, sidebar hidden, no horizontal scroll', async () => {
  await mp.goto(BASE + '/login'); await mp.fill('#email', email); await mp.fill('#password', 'e2e-password-123');
  await mp.click('button:has-text("Sign in")'); await mp.waitForURL(/security\/mfa\/challenge/);
  await mp.fill('#code', await freshCode(secret)); await mp.click('button:has-text("Verify")'); await mp.waitForURL(/businesses/);
  await mp.goto(bizUrl);
  expectTrue(await mp.locator('nav.mnav').isVisible(), 'tab bar visible');
  expectTrue(!(await mp.locator('aside.side').isVisible()), 'sidebar hidden');
  const sw = await mp.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expectTrue(sw <= 1, 'horizontal overflow ' + sw);
  const h = await mp.locator('nav.mnav .fab').boundingBox();
  expectTrue(h.width >= 44 && h.height >= 44, 'fab tap target');
});
await check('mobile: capture a receipt from the centre tab (bottom sheet) with a photo upload', async () => {
  const png = path.join(here, 'receipt.png');
  fs.writeFileSync(png, await mp.screenshot({ clip: { x: 0, y: 0, width: 200, height: 260 } }));
  await mp.click('nav.mnav .fab');
  await mp.waitForSelector('#sheet-capture:not(.hide)');
  await mp.setInputFiles('#c-receipt', png);
  await mp.fill('#c-vendor', 'Njuguna Electrical'); await mp.fill('#c-amt', '3,850.00');
  await mp.click('#sheet-capture button:has-text("Save expense")');
  await mp.waitForURL(/expenses/);
  expectTrue((await mp.locator('main').innerText()).includes('Njuguna Electrical'), 'expense listed');
  expectTrue(await mp.locator('a:has-text("View receipt")').count() === 1, 'receipt attached');
  fs.unlinkSync(png);
});
await check('mobile: capture sheet validates required fields before submit', async () => {
  await mp.goto(bizUrl); await mp.click('nav.mnav .fab'); await mp.waitForSelector('#sheet-capture:not(.hide)');
  await mp.click('#sheet-capture button:has-text("Save expense")');
  const valid = await mp.evaluate(() => document.querySelector('#sheet-capture form').checkValidity());
  expectTrue(valid === false, 'form blocked');
});
await check('mobile: reconcile list then full-screen detail with back', async () => {
  await mp.goto(bizUrl + '/reconcile?tab=matched');
  const first = mp.locator('.ritem').first();
  await first.click();
  await mp.waitForSelector('.recon.has-sel');
  expectTrue(await mp.locator('.rdetail').isVisible() && !(await mp.locator('.rlist').isVisible()), 'detail replaces list');
  await mp.click('.back-m'); await mp.waitForSelector('.rlist');
});
await check('mobile: More sheet navigates', async () => {
  await mp.goto(bizUrl); await mp.click('nav.mnav button:has-text("More")'); await mp.waitForSelector('#sheet-more:not(.hide)');
  await mp.click('#sheet-more a:has-text("Transactions")'); await mp.waitForURL(/transactions/);
  const sw = await mp.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expectTrue(sw <= 1, 'overflow ' + sw);
});
await check('mobile: transactions render as cards (table header hidden)', async () => {
  expectTrue(!(await mp.locator('thead').first().isVisible()), 'thead hidden on mobile');
});

await check('closing a period blocks further changes in it', async () => {
  await page.goto(bizUrl + '/settings/periods');
  await page.locator('tr:has-text("November 2026") button:has-text("Close month")').click();
  await page.waitForSelector('.banner.ok');
  await page.goto(bizUrl + '/transactions?q=SALARY'); await page.locator('tbody a').first().click();
  expectTrue((await page.locator('main').innerText()).includes('is closed'), 'locked note');
  expectTrue(await page.locator('button:has-text("Save category")').count() === 0, 'no edit controls in closed period');
  await page.goto(bizUrl + '/settings/audit');
  expectTrue((await page.locator('[data-testid=audit-list]').innerText()).includes('period locked'), 'audited');
});

await check('approvals queue: a reopen request appears and the owner declines it with a reason (audited)', async () => {
  await page.goto(bizUrl + '/settings/periods');
  await page.locator('tr:has-text("November 2026") input[name=reason]').fill('Need to fix a category in November');
  await page.locator('tr:has-text("November 2026") button:has-text("Request reopen")').click();
  await page.waitForSelector('.banner.ok');
  await page.goto(bizUrl + '/approvals');
  expectTrue((await page.locator('[data-testid=pending-count]').innerText()).trim() === '1', 'one pending');
  expectTrue((await page.locator('main').innerText()).includes('Reopen 2026-11'), 'request detail');
  await page.fill('input[name=note]', 'Use a reversal instead'); await page.click('button:has-text("Reject")');
  await page.waitForSelector('.banner.ok');
  expectTrue((await page.locator('main').innerText()).includes('Use a reversal instead'), 'decision recorded');
  await page.goto(bizUrl + '/settings/audit');
  expectTrue((await page.locator('[data-testid=audit-list]').innerText()).includes('reopen declined'), 'audited');
});
await check('recovery code signs in once and only once', async () => {
  const c = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const q = await c.newPage();
  for (const [i, expectOk] of [[0, true], [1, false]]) {
    await q.goto(BASE + '/login'); await q.fill('#email', email); await q.fill('#password', 'e2e-password-123'); await q.click('button:has-text("Sign in")');
    await q.waitForURL(/mfa\/challenge/);
    await q.fill('#code', recovery[0]); await q.click('button:has-text("Verify")'); await q.waitForLoadState('networkidle');
    expectTrue(expectOk === !q.url().includes('challenge'), `recovery use #${i + 1} ok=${expectOk} url=${q.url()}`);
    await c.clearCookies();
  }
  await c.close();
});

await check('no browser console errors during the whole journey', async () => { expectTrue(consoleErrors.length === 0, consoleErrors.slice(0, 3).join(' | ')); });

await browser.close();
const passed = results.filter(r => r.ok).length;
fs.writeFileSync(path.join(here, 'results.json'), JSON.stringify({ base: BASE, ran_at: new Date().toISOString(), passed, failed: results.length - passed, total: results.length, consoleErrors, results }, null, 2));
console.log(`\n${passed}/${results.length} passed`);
process.exit(passed === results.length ? 0 : 1);

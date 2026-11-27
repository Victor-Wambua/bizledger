/* SYNTHETIC DEMONSTRATION DATA — every record below is generated, none is real.
   Names, phone numbers, receipt codes and amounts are invented. Simulated — design prototype. */
(function () {
  'use strict';
  function rng(seed) { return function () { seed |= 0; seed = seed + 0x6D2B79F5 | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; }; }
  const R = rng(20261127);
  const pick = a => a[Math.floor(R() * a.length)];
  const between = (a, b) => Math.round(a + R() * (b - a));
  const K = 100; // KES -> minor units (cents). Money is always integer minor units.

  const ACCOUNTS = [
    { id: 'mp', name: 'M-Pesa Till', kind: 'Mobile money', mask: 'Till ••• 4471 (synthetic)', opening: 18000 * K },
    { id: 'bk', name: 'Sample Bank — Current', kind: 'Bank', mask: 'A/C ••• 0912 (synthetic)', opening: 320000 * K },
    { id: 'ca', name: 'Cash drawer', kind: 'Cash', mask: 'Cashbook', opening: 9500 * K }
  ];
  const CATEGORIES = ['Sales', 'Invoice payment', 'Stock purchases', 'Rent', 'Salaries', 'Utilities', 'Transport & fuel', 'Airtime & data', 'Bank charges', 'Owner drawings', 'Repairs', 'Transfer', 'Uncategorised'];
  const PAYERS = ['Wanjiru K.', 'J. Otieno', 'Amina H.', 'P. Kamau', 'Faith M.', 'D. Mutua', 'Grace N.', 'S. Wekesa', 'Halima A.', 'B. Kiplagat', 'Mercy W.', 'T. Njoroge'];
  const SUPPLIERS = [['Savannah Cement Co.', 'Stock purchases', 85000, 140000], ['Rift Paints Ltd', 'Stock purchases', 24000, 62000], ['Kijani Steel Works', 'Stock purchases', 40000, 95000]];

  const pad = n => String(n).padStart(2, '0');
  const iso = d => d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate());
  const TODAY = '2026-11-27';
  let n = 0;
  const T = [];
  function add(o) { n++; o.id = 't' + String(n).padStart(4, '0'); o.origin = 'synthetic test data'; o.status = o.status || 'matched'; T.push(o); return o; }
  let rc = 0; const rcpt = () => 'SYN' + (++rc).toString(36).toUpperCase().padStart(5, '0') + 'X';

  for (let d = new Date(Date.UTC(2026, 8, 1)); iso(d) <= TODAY; d = new Date(d.getTime() + 864e5)) {
    const day = iso(d), dow = d.getUTCDay(), dom = d.getUTCDate();
    if (dow !== 0) { // Sundays closed
      const cnt = between(3, 6);
      for (let i = 0; i < cnt; i++) add({ date: day, time: pad(between(8, 18)) + ':' + pad(between(0, 59)), acct: 'mp', desc: 'Customer Payment from 07•• ••• ' + between(100, 999) + ' - ' + pick(PAYERS), ref: rcpt(), amt: between(300, 9000) * K, cat: 'Sales', match: 'Cashbook · daily till sales' });
      if (R() < .35) add({ date: day, time: '15:00', acct: 'ca', desc: 'Cash sale (cashbook entry)', amt: between(500, 6000) * K, cat: 'Sales', match: 'Cashbook' });
    }
    if (dow === 1) { const s = pick(SUPPLIERS); add({ date: day, time: '10:' + pad(between(0, 59)), acct: 'bk', desc: 'EFT TO ' + s[0].toUpperCase() + ' (synthetic)', ref: 'BNK' + between(10000, 99999), amt: -between(s[2], s[3]) * K, cat: s[1], match: 'Supplier invoice on file' }); }
    if (dow === 5) { const sw = between(55000, 80000) * K; add({ date: day, time: '17:30', acct: 'mp', desc: 'Withdraw to bank — sweep', ref: rcpt(), amt: -sw, cat: 'Transfer', match: 'Transfer pair' }); add({ date: day, time: '17:31', acct: 'bk', desc: 'MPESA SWEEP IN', ref: 'BNK' + between(10000, 99999), amt: sw, cat: 'Transfer', match: 'Transfer pair' }); }
    if (dow !== 0 && R() < .45) add({ date: day, time: '12:' + pad(between(0, 59)), acct: 'mp', desc: pick(['Pay Till to ••4402 - Shell fuel (synthetic)', 'Pay Till to ••7731 - Matatu fare (synthetic)', 'Pay Till to ••2058 - Lunch caterer (synthetic)']), ref: rcpt(), amt: -between(250, 3200) * K, cat: pick(['Transport & fuel', 'Transport & fuel', 'Owner drawings']), match: 'Rule' });
    if (dom === 1) add({ date: day, time: '09:00', acct: 'bk', desc: 'STANDING ORDER RENT - KITENGELA PLAZA (synthetic)', ref: 'BNK' + between(10000, 99999), amt: -45000 * K, cat: 'Rent', match: 'Recurring' });
    if (dom === 5) { add({ date: day, time: '11:00', acct: 'bk', desc: 'SALARY - A. MWENDWA (synthetic)', ref: 'BNK' + between(10000, 99999), amt: -28000 * K, cat: 'Salaries', match: 'Recurring' }); add({ date: day, time: '11:01', acct: 'bk', desc: 'SALARY - C. OMONDI (synthetic)', ref: 'BNK' + between(10000, 99999), amt: -34000 * K, cat: 'Salaries', match: 'Recurring' }); }
    if (dom === 10) add({ date: day, time: '08:15', acct: 'mp', desc: 'Pay Bill to 888880 - Prepaid power (synthetic)', ref: rcpt(), amt: -7800 * K, cat: 'Utilities', match: 'Recurring' });
    if (dom === 14 || dom === 28) add({ date: day, time: '08:40', acct: 'mp', desc: 'Airtime / data bundle (synthetic)', ref: rcpt(), amt: -1000 * K, cat: 'Airtime & data', match: 'Rule' });
    if (dom === 20) add({ date: day, time: '14:00', acct: 'bk', desc: 'BANK CHARGES / LEDGER FEE', ref: 'BNK' + between(10000, 99999), amt: -between(900, 1600) * K, cat: 'Bank charges', match: 'Rule' });
  }
  // Seed meaningful month-on-month movements (Nov repairs & fuel up) — still synthetic.
  add({ date: '2026-11-08', time: '16:20', acct: 'bk', desc: 'EFT TO NJUGUNA ELECTRICAL (synthetic)', ref: 'BNK55120', amt: -38500 * K, cat: 'Repairs', match: 'Receipt R-0412' });
  add({ date: '2026-11-19', time: '09:12', acct: 'mp', desc: 'Pay Till to ••9013 - Auto garage (synthetic)', ref: rcpt(), amt: -12400 * K, cat: 'Repairs', match: 'Receipt R-0419' });
  // Paid invoices (matched)
  add({ date: '2026-11-04', time: '10:05', acct: 'bk', desc: 'TRF MWALIMU CONTRACTORS REF INV1036', ref: 'BNK70011', amt: 96000 * K, cat: 'Invoice payment', match: 'Invoice INV-1036' });
  add({ date: '2026-10-22', time: '10:05', acct: 'bk', desc: 'TRF SUNRISE ACADEMY REF INV1031', ref: 'BNK69022', amt: 54000 * K, cat: 'Invoice payment', match: 'Invoice INV-1031' });
  add({ date: '2026-11-12', time: '13:45', acct: 'bk', desc: 'TRF KIJIJI HOMES REF INV1039 PART', ref: 'BNK71230', amt: 60000 * K, cat: 'Invoice payment', match: 'Invoice INV-1039 (part)' });

  // Items needing attention (reconciliation + categorisation) — hand-crafted for the demo
  add({ id_: 'R1', date: '2026-11-24', time: '09:30', acct: 'bk', desc: 'TRF ACME BUILDERS LTD REF INV1038', ref: 'BNK72001', amt: 148500 * K, cat: 'Invoice payment', status: 'review', rid: 'R1' });
  add({ date: '2026-11-25', time: '14:02', acct: 'mp', desc: 'Customer Payment from 07•• ••• 118 - J. Otieno', ref: 'SYN9Q2R1X', amt: 32000 * K, cat: 'Invoice payment', status: 'review', rid: 'R2' });
  add({ date: '2026-11-26', time: '08:11', acct: 'mp', desc: 'Pay Bill to 888880 - Prepaid power (synthetic)', ref: 'SYN9Q3A2X', amt: -4200 * K, cat: 'Utilities', status: 'review', rid: 'R3' });
  add({ date: '2026-11-26', time: '08:13', acct: 'mp', desc: 'Pay Bill to 888880 - Prepaid power (synthetic)', ref: 'SYN9Q3A5X', amt: -4200 * K, cat: 'Utilities', status: 'review', rid: 'R3b' });
  add({ date: '2026-11-25', time: '11:48', acct: 'bk', desc: 'CASH DEP KITENGELA BR', ref: 'BNK72044', amt: 20000 * K, cat: 'Uncategorised', status: 'unmatched', rid: 'R4' });
  add({ date: '2026-11-26', time: '16:55', acct: 'mp', desc: 'Pay Till to ••5530 - Mwangi Hardware Supplies (synthetic)', ref: 'SYN9Q3B8X', amt: -2350 * K, cat: 'Stock purchases', status: 'unmatched', rid: 'R5' });
  add({ date: '2026-11-27', time: '07:40', acct: 'mp', desc: 'Pay Till to ••6190 - Kamau Mini Mart (synthetic)', ref: 'SYN9Q4C1X', amt: -1850 * K, cat: 'Uncategorised', status: 'unmatched', rid: 'R6' });
  // Uncategorised queue (not reconciliation, but categorisation)
  [['2026-11-23', 'Pay Till to ••3321 - Lena Salon (synthetic)', -1500, 'mp'], ['2026-11-24', 'Pay Bill to 303030 - Water utility (synthetic)', -2900, 'mp'], ['2026-11-25', 'Pay Till to ••7788 - KPLC token (synthetic)', -5000, 'mp'], ['2026-11-26', 'Pay Till to ••1203 - Rift Paints Ltd (synthetic)', -9800, 'mp'], ['2026-11-26', 'SAFARICOM DATA BUNDLE (synthetic)', -2000, 'mp'], ['2026-11-27', 'Pay Till to ••4402 - Shell fuel (synthetic)', -3300, 'mp']].forEach(r => add({ date: r[0], time: '10:10', acct: r[3], desc: r[1], ref: rcpt(), amt: r[2] * K, cat: 'Uncategorised', status: 'review', rid: null, needsCat: true }));

  T.sort((a, b) => (a.date + a.time).localeCompare(b.date + b.time));
  T.forEach((t, i) => { t.id = 't' + String(i + 1).padStart(4, '0'); t.cashbookDup = false; });

  const CUSTOMERS = [
    { id: 'c1', name: 'Acme Builders Ltd', phone: '07•• ••• 201' }, { id: 'c2', name: 'Mwalimu Contractors', phone: '07•• ••• 330' },
    { id: 'c3', name: 'Kijiji Homes', phone: '07•• ••• 118' }, { id: 'c4', name: 'Sunrise Academy', phone: '07•• ••• 774' },
    { id: 'c5', name: 'J. Otieno', phone: '07•• ••• 118' }, { id: 'c6', name: 'Baraka Joinery', phone: '07•• ••• 642' }
  ];
  const INVOICES = [
    { id: 'INV-1031', cust: 'c4', issued: '2026-10-01', due: '2026-10-31', total: 54000 * K, paid: 54000 * K, status: 'paid', items: [['Roofing sheets 30 pcs', 54000]] },
    { id: 'INV-1036', cust: 'c2', issued: '2026-10-20', due: '2026-11-19', total: 96000 * K, paid: 96000 * K, status: 'paid', items: [['Cement 120 bags', 96000]] },
    { id: 'INV-1038', cust: 'c1', issued: '2026-11-03', due: '2026-11-23', total: 150000 * K, paid: 0, status: 'overdue', items: [['Steel bars (bundle)', 110000], ['Delivery', 40000]] },
    { id: 'INV-1039', cust: 'c3', issued: '2026-11-05', due: '2026-12-05', total: 185000 * K, paid: 60000 * K, status: 'part', items: [['Paint 200 L', 120000], ['Fittings', 65000]] },
    { id: 'INV-1040', cust: 'c6', issued: '2026-10-12', due: '2026-11-11', total: 41500 * K, paid: 0, status: 'overdue', items: [['Timber', 41500]] },
    { id: 'INV-1042', cust: 'c2', issued: '2026-11-15', due: '2026-12-15', total: 72000 * K, paid: 0, status: 'sent', items: [['Cement 90 bags', 72000]] },
    { id: 'INV-1044', cust: 'c5', issued: '2026-11-20', due: '2026-12-04', total: 32000 * K, paid: 0, status: 'sent', items: [['Tiles 40 sqm', 32000]] },
    { id: 'INV-1045', cust: 'c1', issued: '2026-11-26', due: '2026-12-26', total: 28500 * K, paid: 0, status: 'draft', items: [['Plumbing fittings', 28500]] }
  ];
  const RECEIPTS = [
    { id: 'R-0412', date: '2026-11-08', vendor: 'Njuguna Electrical', amt: 38500 * K, cat: 'Repairs', txn: true },
    { id: 'R-0419', date: '2026-11-19', vendor: 'Auto garage', amt: 12400 * K, cat: 'Repairs', txn: true },
    { id: 'R-0423', date: '2026-11-26', vendor: 'Mwangi Hardware Supplies', amt: 2350 * K, cat: 'Stock purchases', txn: false, photo: true },
    { id: 'R-0424', date: '2026-11-26', vendor: 'Kamau Mini Mart', amt: 1850 * K, cat: '', txn: false, photo: true },
    { id: 'R-0425', date: '2026-11-26', vendor: 'KPLC', amt: 4200 * K, cat: 'Utilities', txn: false, photo: true }
  ];
  const RECON = {
    R1: { kind: 'invoice', txn: null, cand: 'INV-1038', confidence: 'medium', checks: [['Reference', 'Bank ref "INV1038" = invoice INV-1038', 'ok'], ['Payer', 'ACME BUILDERS LTD = Acme Builders Ltd', 'ok'], ['Amount', 'Paid KES 148,500 vs invoiced KES 150,000 (short KES 1,500)', 'warn'], ['Date', 'Paid 1 day after the due date', 'ok']], note: 'Short by KES 1,500 — possibly a withholding or bank charge. Approving records the part-payment; KES 1,500 stays outstanding on the invoice. Nothing is written off.' },
    R2: { kind: 'invoice', txn: null, cand: 'INV-1044', confidence: 'medium', checks: [['Amount', 'KES 32,000 = invoice INV-1044 KES 32,000', 'ok'], ['Payer', 'Payer "J. Otieno" = customer J. Otieno', 'ok'], ['Reference', 'No invoice number in M-Pesa details', 'warn'], ['Date', 'Paid 5 days after issue, before due date', 'ok']], note: 'Exact amount and payer; no invoice reference was given, so the match is suggested for your approval.' },
    R3: { kind: 'duplicate', txn: null, cand: 'R3b', confidence: 'low', checks: [['Amount', 'Both KES 4,200', 'warn'], ['Time', '2 minutes apart', 'warn'], ['Receipt codes', 'Different receipt codes — both completed', 'ok'], ['Receipt on file', 'One utility receipt (R-0425) for KES 4,200', 'warn']], note: 'Two identical prepaid-power payments within minutes. Only one receipt exists. Mark as a genuine second payment, or flag it to raise with the provider. Neither record is deleted.' },
    R4: { kind: 'none', txn: null, cand: null, confidence: 'none', checks: [['Amount', 'No open invoice for KES 20,000', 'bad'], ['Payer', 'Branch cash deposit — payer not named', 'bad'], ['Receipt', 'No receipt or cashbook entry for 25 Nov', 'bad']], note: 'No candidate found. Choose what this was; the bank line itself is never changed.' },
    R5: { kind: 'receipt', txn: null, cand: 'R-0423', confidence: 'high', checks: [['Amount', 'KES 2,350 = receipt R-0423', 'ok'], ['Vendor', 'Mwangi Hardware Supplies = payee', 'ok'], ['Date', 'Same day (26 Nov)', 'ok']], note: 'A receipt photo captured on mobile matches this payment.' },
    R6: { kind: 'receipt', txn: null, cand: 'R-0424', confidence: 'medium', checks: [['Amount', 'KES 1,850 = receipt R-0424', 'ok'], ['Vendor', 'Kamau Mini Mart = payee', 'ok'], ['Category', 'Receipt has no category — needs one', 'warn']], note: 'Amount and vendor agree; category is missing.' }
  };
  T.forEach(t => { if (t.rid && RECON[t.rid]) RECON[t.rid].txn = t.id; if (t.rid === 'R3b') RECON.R3.txn2 = t.id; });
  T.filter(t => t.rid === 'R3b').forEach(t => { t.hidden = true; });

  const RULES = [['KPLC|power|token', 'Utilities'], ['water', 'Utilities'], ['fuel|shell', 'Transport & fuel'], ['safaricom|airtime|data bundle', 'Airtime & data'], ['paints|steel|cement|hardware', 'Stock purchases'], ['salon|mini mart|lunch', 'Owner drawings']];
  const TEAM = [{ n: 'Njeri Kariuki (synthetic)', r: 'Owner', mfa: true }, { n: 'Peter Ochieng (synthetic)', r: 'Accountant', mfa: true }, { n: 'Esther Wambui (synthetic)', r: 'Staff', mfa: false }];
  const PERIODS = [{ id: '2026-09', label: 'Sep 2026', locked: true, by: 'Peter Ochieng', on: '2026-10-08' }, { id: '2026-10', label: 'Oct 2026', locked: true, by: 'Peter Ochieng', on: '2026-11-07' }, { id: '2026-11', label: 'Nov 2026', locked: false }];
  const AUDIT = [
    { at: '2026-11-07 16:02', who: 'Peter Ochieng', act: 'Locked period Oct 2026', detail: 'All 134 transactions reconciled; totals frozen.' },
    { at: '2026-11-06 11:20', who: 'Peter Ochieng', act: 'Category changed', detail: 'KPLC token: Uncategorised → Utilities (txn in Oct 2026)' },
    { at: '2026-11-04 10:07', who: 'System', act: 'Matched to invoice', detail: 'TRF MWALIMU CONTRACTORS → INV-1036 (exact amount + reference)' },
    { at: '2026-11-03 09:44', who: 'System', act: 'Import batch IMP-0007', detail: 'Sample Bank A CSV · 61 rows · 3 duplicates skipped (kept, flagged)' }
  ];
  const SAMPLES = {
    mpesa: { name: 'mpesa-statement-SYNTHETIC.csv', label: 'M-Pesa statement (CSV extracted from PDF)', hash: 'h-mp-9f3a', head: ['Receipt No.', 'Completion Time', 'Details', 'Transaction Status', 'Paid In', 'Withdrawn', 'Balance'],
      rows: [['SYNA1B2C3X', '2026-11-27 07:40:12', 'Pay Till to ••6190 - Kamau Mini Mart', 'Completed', '', '-1,850.00', '23,410.00'], ['SYNA1B2C4X', '2026-11-27 09:02:31', 'Customer Payment from 07•• ••• 552 - Amina H.', 'Completed', '3,200.00', '', '26,610.00'], ['SYNA1B2C5X', '2026-11-27 09:30:00', 'Pay Bill to 888880 - Prepaid power', 'Failed', '', '-500.00', '26,610.00'], ['SYNA1B2C6X', '2026-11-27 10:15:44', 'Customer Payment from 07•• ••• 330 - D. Mutua', 'Completed', '1,450.00', '', '28,060.00'], ['SYNA1B2C3X', '2026-11-27 07:40:12', 'Pay Till to ••6190 - Kamau Mini Mart', 'Completed', '', '-1,850.00', '23,410.00']], note: 'Layout modelled on public descriptions (receipt, completion time, details, status, paid in, withdrawn, balance). Real statements are a stamped PDF and layout can vary.' },
    bankA: { name: 'bank-a-current-SYNTHETIC.csv', label: 'Sample Bank A — CSV (debit/credit columns)', hash: 'h-ba-21c7', head: ['Date', 'Narrative', 'Debit', 'Credit', 'Running Balance'],
      rows: [['24/11/2026', 'TRF ACME BUILDERS LTD REF INV1038', '', '148500.00', '412300.00'], ['25/11/2026', 'CASH DEP KITENGELA BR', '', '20000.00', '432300.00'], ['26/11/2026', 'EFT TO RIFT PAINTS LTD', '31200.00', '', '401100.00'], ['26/11/2026', 'BANK CHARGES', '1150.00', '', '399950.00']], note: 'dd/mm/yyyy dates, separate debit and credit columns, no currency column.' },
    bankB: { name: 'bank-b-statement-SYNTHETIC.xlsx', label: 'Sample Bank B — Excel (single signed amount)', hash: 'h-bb-77d0', head: ['Txn Date', 'Particulars', 'Ref', 'Amount', 'Ccy'],
      rows: [['24-Nov-26', 'POS SETTLEMENT', 'POS8812', '18,420.50', 'KES'], ['25-Nov-26', 'SUPPLIER PMT KIJANI STEEL', 'EFT5521', '-64,000.00', 'KES'], ['26-Nov-26', 'LEVY / EXCISE', 'CHG0033', '-120.00', 'KES'], ['27-Nov-26', 'TRF IN BARAKA JOINERY INV1040', 'EFT5530', '41,500.00', 'KES']], note: 'Single signed amount column, DD-Mon-YY dates, currency per row.' }
  };
  window.BL = { K, TODAY, ACCOUNTS, CATEGORIES, TXNS: T, CUSTOMERS, INVOICES, RECEIPTS, RECON, RULES, TEAM, PERIODS, AUDIT, SAMPLES };
})();

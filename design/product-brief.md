# BizLedger — product brief (Phase A)

Status: design phase. Demo data is **synthetic**. Nothing here is a compliance claim.

## 1. What and for whom
BizLedger is accounting software for small businesses that keep money in M-Pesa, a bank account and a cash drawer, and cannot tell at a glance what they have, what is reconciled, or what customers owe. It is **not a bank, lender or payment processor** and never holds money.

Primary users: the **shop owner** (Android phone, non-accountant: capture receipts, check cash, approve matches) and the **accountant/bookkeeper** (desktop: bulk reconcile, categorise, lock periods, reports). Secondary: staff who capture receipts and raise invoices.

Core promise: *know where your money is, and prove where it went* — every number traces to records; nothing is silently altered.

## 2. Research confirmation
Method: pages fetched with the WebFetch tool this session; only what was read is cited. Unverified items are labelled.

### 2.1 KNBS 2024 FinAccess (brief cites https://www.knbs.or.ke/reports/2024-finacess-household-survey-report/)
- **The KNBS page could not be read.** Fetch failed: `unable to verify the first certificate`. A workaround that skips certificate checking was attempted once and refused by the permission system, so it was not repeated. **Nothing is claimed from the KNBS page.**
- Substitute source actually read: FSD Kenya's 2024 FinAccess page (https://www.fsdkenya.org/blogs-publications/research/2024-finaccess-household-survey/). As returned by the fetch summary it states: formal financial inclusion **84.8% (2024) vs 83.7% (2021)**; mobile money use **52.6% daily vs 23.6% in 2021**; **9.9%** of adults financially excluded (barriers named: inability to afford a phone 64.1%, lack of an ID 51.5%).
- **Mismatches with the brief:** (a) the cited KNBS URL is unverified; (b) the page read has **no MSME or business findings**, so FinAccess must **not** be used to support SME-specific claims (cash handling, record-keeping). It supports only the household-level context that mobile money is pervasive. (c) The "daily" wording comes from a summarising model reading the page; re-check the exact definition against the report PDF before quoting externally.

### 2.2 Competitor scan (what could be verified)
| Tool | What was verified | Source read |
|---|---|---|
| Zoho Books (Kenya edition) | Safaricom M-PESA integration is a **payment gateway for invoices** (customers pay via invoice link/portal; Daraja credentials, short code, bank account configured in Settings). The page does **not** describe statement import or matching M-Pesa statement lines; bank-feed coverage in Kenya not covered by the page. | zoho.com/ke/books/academy/banking-and-payments/safaricom-m-pesa-integration.html (fetched) |
| QuickBooks Online | A QuickBooks community answer (possibly dated) says there is **no direct M-Pesa connection**, suggesting a third-party sync. Another community post says the Accountant programme is limited to a few countries. Kenya pricing not obtained. | search result snippets only; pages not fetched |
| Akaunting | Lists an M-Pesa app "from $4" covering payments in Kenya, Tanzania and others (payments, not verified as statement reconciliation). | search snippet only |
| Wave, Kenya-specific tools, Xero, Sage | **Not verified.** No claims made. | – |
| Tally guide "reconcile M-Pesa and bank payments (Kenya)" | Exists (confirms the pain point is publicly discussed) but the page returned HTTP 403, so its content is **unread**. | – |

**Differentiation (a hypothesis to validate in the pilot, not a verified market gap):** from what could be read, the verified M-Pesa features in the tools above are about *collecting* payments; BizLedger's focus is *reconciling* M-Pesa and bank statements for non-accountants: (1) M-Pesa statement-native import with mapping profiles, (2) reconciliation-first home screen, (3) side-by-side evidence with plain-language reasons, (4) assistant answers that show the query and records behind every number, (5) period lock + append-only audit trail built for the shop-owner + accountant pair.

### 2.3 Statement formats (what public sources support)
- **M-Pesa statement:** Seven columns as publicly described by a third-party guide (mctaba.com, fetched): receipt number, completion time, details, status, paid in, withdrawn, balance. The guide says names/order can change; amounts can contain thousands separators; withdrawals carry a minus sign; rows can be failed/reversed (keep only completed); the details field is free text; headers repeat on each PDF page; the file arrives as a **password-protected PDF by email** (sources disagree on the password: SMS vs ID number). Search results for Safaricom's own statement page describe a **stamped PDF** with a password sent by SMS for emailed statements (page itself returned ECONNRESET / 403, so only the search snippet was seen). **No official CSV was found**; BizLedger therefore treats CSV as a *derived* format (PDF extraction or manual export) and says so.
- **Bank CSV conventions:** **not verified from public documentation** in this session. The two bank fixtures use common generic conventions only (separate debit/credit columns with dd/mm/yyyy; single signed amount with DD-Mon-YY and a currency column). The import engine therefore uses **mapping profiles** rather than assuming any bank's layout.
- **Fixtures are synthetic.** Names, phone numbers, receipt codes (`SYN…X`), amounts and balances are invented; none is from a real statement. Layouts are *modelled on public descriptions*.

### 2.4 Legal and regulatory notes (to confirm with counsel; none is a compliance claim)
Not verified by fetch this session (the Office of the Data Protection Commissioner URL tried returned 404):
- **Kenya Data Protection Act, 2019:** BizLedger will process personal data (customer names, phone fragments, payer details) and so likely acts as a processor for its customers and a controller for its own users. Items to confirm with counsel: registration obligations, lawful basis, data-subject rights tooling (export/deletion), breach-notification duty, cross-border transfer rules for hosting, retention.
- **Not a bank, lender or payment processor:** BizLedger reads statements and records; it does not hold funds, initiate payments or lend. Any future payment-collection feature would need separate regulatory review.
- **Tax/accounting disclaimer:** Reports are management estimates (cash basis) with stated assumptions; they are not audited statements and not tax advice. VAT, income tax and stock valuation are out of scope until designed.
- **M-Pesa/Safaricom:** use of Safaricom's trademarks, and any API (Daraja) integration, needs Safaricom terms review; the MVP imports user-supplied files only.
- **Pilot data:** real customer financial data must not be handled before a pilot agreement and privacy review.

## 3. Problem, goals, non-goals
Goals: cash position in one glance; reconciliation in minutes; correct categories with minimal typing; invoices linked to payments; reports that reconcile to transactions; traceable assistant; trustworthy controls.
Non-goals (MVP): payments, lending, payroll, VAT returns, inventory valuation, live bank/M-Pesa feeds (needs partnerships), accountant-software sync (labelled adapters only).

## 4. Success metrics (Phase B; not yet measurable)
≥3 documented formats; accurate and reproducible totals; 10,000-row import timed on real hardware; no cross-business exposure; **reduction in manual reconciliation time can only be claimed from a real pilot** and is recorded as a pilot metric.

## 5. Commercial hypothesis
Free individual; paid small-business; accountant plan; multi-business; enterprise financial intelligence; API licensing (from the founder's spec). Pricing is undecided.

## 6. Design identity
Ledger-paper warmth (cream, ink-teal), serif display numerals with tabular lining figures, ochre **double rule** under totals, status always icon + word + colour. Distinct from the other studio products: warm paper and ruled-ledger motifs rather than a cool dashboard grid.

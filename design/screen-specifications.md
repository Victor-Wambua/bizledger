# Screen specifications

Each spec: purpose · content · interactions · states · rules. Implemented in `prototype/` (route in brackets). Money = integer minor units, formatted `KES 1,234.00`.

## Sign in / two-step (`#/login`)
Email + password → code. Validation: email format; password ≥8 chars. Errors inline, first invalid field focused. Wrong credentials and wrong code have distinct messages. States: error. Link to onboarding.

## Onboarding (`#/onboarding`)
3 steps (business, accounts, first import). Required: name, type; ≥1 account. Back preserves state.

## Home (`#/dashboard`)
Cash today (sum opening + all non-voided transactions) with per-account lines; month-to-date in/out/estimated surplus (transfers excluded); customers owe (excludes drafts) with overdue count; 10-week cash-flow chart + table alternative; "Needs you" (reconcile count, categorise count, overdue, period open). Mobile: quick actions row (Capture, Approve (n), Ask) first. Empty business: empty state with import CTA.

## Reconcile (`#/reconcile`)
Tabs Needs review / Unmatched / Matched with counts. List (confidence chip) + detail: statement line (unchanged) vs candidate (invoice, receipt, second payment, or none), reasons list (✓ ! ×), explanatory note, actions. Actions: Approve · Not a match · Ask accountant (Staff: disabled approve, "send to accountant"); unmatched: record as cash sale / owner top-up / link to invoice (dialog, validated) / ask; duplicate: genuine second payment / flag. Undo toast 8 s. Keyboard J K A R. Locked period refuses. Empty: "Nothing left in this list". Mobile: list → full-screen detail with back.

## Categorise (`#/categorise`)
Queue of uncategorised payments. Card: date, account, description, amount, suggestion + rule text, top-4 buttons (1–4), more categories select, skip. Swipe right accepts, left skips; Enter accepts; S skip; Z undo. Every change audited; locked/Staff refused with reason. Empty: "All caught up".

## Transactions (`#/transactions`)
Search + account/status/category/month filters, live count + net, sortable by date desc, "show 40 more", CSV export of the filtered set, row → drawer. Drawer: amount, status, locked-period note, imported fields marked "as imported", category editor (disabled when locked/Staff), reference, match, origin, history timeline. Empty search state with Clear.

## Import (`#/import`)
Step 1 choose a sample or file (type/size validated); step 2 mapping preview with per-column selects (Date + amount required); step 3 loading → result (new, duplicates kept & flagged, failed shown, needs category). Re-import of same fingerprint blocked.

## Invoices (`#/invoices`)
Status pills (All/Overdue/Sent/Part-paid/Paid/Drafts); table (mobile: cards); drawer with items, paid, outstanding, matched payments, send/remind (simulated), customer statement dialog. New invoice dialog: customer, issue/due dates (due ≥ issue), description, amount >0 → saved as draft, audited.

## Expenses & receipts (`#/expenses`)
Receipts list with match status. Capture: viewfinder (simulated), pre-filled fields to confirm, validation (vendor, date, amount>0, category), saved + audited, proposes matching payment. Mobile = bottom sheet from the centre tab.

## Reports (`#/reports`)
Period (Nov open / Oct locked). Tabs: Cash flow · Income & expenses (with Assumptions card) · Expense breakdown (share bars, vs same days of prior month) · Outstanding. "Reconciles to N transactions · view them" drills into Transactions for that month. Export CSV (generated); Excel/PDF simulated. Hidden from Staff.

## Ask BizLedger (`#/assistant`)
Suggested questions + free text (≤200 chars). Deterministic intents: spend, increases, who owes, largest, cash, income, profit estimate. Each answer: figure sentence, expandable query text, exact rows (rows open transactions), note on assumptions. Unknown → refuses to guess, no figure. No language model.

## Settings & controls (`#/settings`)
Business (profile, categories) · Team & roles (invite, validated) · Periods (lock; unlock requires ≥8-char reason, audited) · Audit log (append-only, newest first) · Import profiles · Security & privacy (statements of intent; export/deletion simulated) · Demo states (loading/empty/error/success).

## Global
Business switcher (second business is empty: isolation demo) · role view (Owner/Accountant/Staff, prototype-only) · notifications menu deep-links · theme toggle (persisted locally) · Simulated ribbon on every screen.

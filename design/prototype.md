# Clickable prototype

**Open:** `cd bizledger && node tools/serve.mjs design 4340` then http://localhost:4340/prototype/ (or open `design/prototype/index.html` directly; no build, no CDN). Starts at sign-in: any valid email + 8+ chars + any 6-digit code (000000 shows the error state). Or jump straight to `#/dashboard`.

Files: `index.html`, `styles.css`, `tokens.css` (copy of shared tokens), `data.js` (**synthetic** fixtures: 488 transactions across Sep–Nov 2026, 3 accounts, 8 invoices, receipts, 6 reconciliation cases), `app.js` (router, screens, deterministic assistant). Every screen carries the ribbon "Simulated — design prototype · Synthetic demonstration data". All behaviour is in-memory; nothing is sent anywhere; reload resets.

## What works
Sign-in + two-step + onboarding validation · Home figures computed from data · Reconcile (approve/reject/undo/link invoice/ask, keyboard) updating invoices and counts · Categorise (buttons, keys, swipe, undo, skip) · Transactions (search, filters, drawer, audited category change, locked-period refusal, CSV export) · Import (3 formats, mapping validation, loading, result, duplicate-file block, unsupported-file rejection) · Invoices (filter, create with validation, drawer, statement) · Receipt capture (sheet/dialog, validation) · Reports (tabs, periods, assumptions, drill-down, CSV) · Assistant (7 intents, query + rows, refusal) · Settings (periods lock/unlock with reason, invite validation, audit log, states gallery) · Role view (Staff restrictions) · business switch (empty second business) · dark/light.

## What is simulated
No backend, accounts, MFA, email, PDF/Excel export, receipt reading, M-Pesa/bank connections, or real file parsing (only three built-in sample statements are processed). Sending invoices/reminders and invitations are toasts.

## Verification (executed)
`tools/clickthrough.mjs` (Playwright, headless Chromium): **131/131 checks passed** across desktop 1440×900 and mobile 390×844 (touch), **0 console errors**. Checks include validation messages, undo, keyboard shortcuts, swipe, duplicate-import block, locked-period refusal, audit entries, report totals equal to independently-summed transactions, assistant figure equals report, assistant refusal, role restrictions, business isolation, CSV downloads. Results: `screenshots/clickthrough-results.json`. Contrast: `screenshots/contrast-results.json`. 78 screenshots in `screenshots/` were viewed and several layout bugs fixed (mobile header overflow, dashboard grid on mobile, dialogs persisting across navigation, Esc closing two layers).

# Design review vs requirements

Spec: `../specs/03-bizledger.md`; standards: `STUDIO.md` Phase A.

## Requirement coverage (design level)
| Spec item | Designed | Where |
|---|---|---|
| A Business mgmt: registration, multiple businesses, roles, periods, currency | Yes (onboarding, switcher, team, periods, currency field). Invitation flow validated; financial-year setting present | prototype Settings/Onboarding |
| B Import: CSV/Excel/PDF/mobile money/cash; mapping profiles; ≥3 formats | Yes: 3 documented synthetic layouts + mapping step; PDF handled as "supported PDF → extracted rows" in design only; cash via cashbook entries (displayed, no entry form) | import, `data.js` |
| C Processing: normalise, categorise, duplicates, missing info, recurring, transfers | Shown in import result, categorise rules, transfer pairs, "recurring" tags in fixtures. **Recurring-payment detection has no dedicated screen** | – |
| D Reconciliation, manual review, never alter | Yes, core workflow | reconcile |
| E Invoices + expenses + receipts + statements | Yes (no invoice PDF layout, no VAT) | invoices/expenses |
| F Financial intelligence with stated assumptions | Yes: cash flow, P&L estimate, breakdown, outstanding | reports |
| G Assistant traceable, deterministic | Yes (7 intents, query + rows, refusal) | assistant |
| H Export | CSV real in prototype; Excel/PDF/API designed as simulated | reports |
| I Controls: audit, period lock, approvals, change tracking, recon status | Yes; **role-based approval workflow is minimal** (Staff → "send to accountant"; no approver queue screen) | settings |

## Studio-standard checks
Own visual identity ✔ · distinct mobile ✔ · synthetic labelling on every screen ✔ · simulated labelling ✔ · no CDN ✔ · primary workflows ✔ · empty/loading/error/success ✔ · light + dark ✔ · verified in headless Chromium with click-through, console errors (0) and contrast ✔ · no tool/AI attribution in files or commits ✔.

## Honest gaps
1. **Research:** KNBS page unreadable (certificate error); FinAccess figures come from FSD Kenya page; no SME data in it. Competitor coverage partial (Wave/Xero/Sage/Kenya-specific tools unverified; QuickBooks/Akaunting from snippets). Bank CSV conventions unverified. Safaricom's own statement page could not be fetched.
2. **No user research:** journeys are reasoned, not tested with shop owners or accountants. Persona names are fictional.
3. **Wireframes** were drawn after the prototype structure was settled; they document rather than explore alternatives, and use legend markers, not leader lines.
4. **Hi-fi** = screenshots of the prototype plus a token sheet; there is no separate static Figma-style hi-fi set. Tablet width not separately captured.
5. **Accessibility:** no screen-reader test, partial focus management (see accessibility.md).
6. **Prototype fidelity:** the assistant's query text is display text for a future SQL engine; calculations run in JS. Import only parses three built-in samples. Swipe tested with mouse events, not on a physical Android device.
7. **Content:** English only; Swahili not designed. KES-first; multi-currency design deferred.
8. **Not designed:** invoice PDF/branding, VAT, recurring-payment screen, approver queue, accountant multi-business dashboard, billing/plans, API console, onboarding of a real mobile-money API.
9. Cash-drawer balance shown without a cash-count/blind-close flow.

## Open questions (non-blocking)
- Is M-Pesa **paybill/till portal CSV** (business statements) a first-class format for the pilot? Needs a real sample under a data-handling agreement.
- Which bank(s) will the pilot business use (to replace generic layouts with verified ones)?
- Should Staff approvals route to the Owner or Accountant by default?

## Readiness
Design package is sufficient to start Phase B spec work. Legal/privacy items in `product-brief.md` §2.4 need counsel before any real data is handled.

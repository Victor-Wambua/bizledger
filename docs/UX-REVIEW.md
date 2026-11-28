# UX review

Scope: the running Laravel app with the synthetic demo seed, reviewed as owner and bookkeeper at 375x812 (touch) and 1280x800, light and dark, by Playwright screenshots and a scripted error-state check. Focus: a shop owner on a phone recording sales/expenses, statement import, report readability, money formatting, error states.

## Findings

| Sev | Screen | Problem | Fix | Status |
|---|---|---|---|---|
| High | Import (mobile) | Page wider than the viewport; Recent imports table clipped, cards overflowed | Grid children may shrink; Recent imports rendered as stacked cards on phones | Fixed |
| High | Expenses (mobile) | Card rows narrower than their wrapper, amounts misaligned | Card-table body now fills the wrapper | Fixed |
| High | Reports > Income & expenses (mobile) | Expense and Transactions columns cut off; profit figure unreadable | Compact table, count column hidden on phones | Fixed |
| Medium | Reports, statement | Inline `onchange`/`onclick` handlers and an inline theme script, against the no-inline-script rule | Moved to external JS (`data-autosubmit`, `data-print`, `theme-init.js`) | Fixed, test added |
| Medium | Amount fields | Free text accepted; invalid input only failed after a round trip with a terse message | `pattern` + plain-language title, `autocomplete=off` on invoice, expense, cash-entry and capture amounts | Fixed |
| Medium | Page headers (mobile) | Description squeezed into a narrow column beside controls | Header text takes a full row | Fixed |
| Low | Transactions filters (mobile) | Search box truncated, uneven control sizes | Search full width, selects two per row | Fixed |
| Low | Home | No one-tap "record a cash sale" from Home; cash entry lives on Transactions | Added in round 2 | Fixed (round 2) |
| Low | Server error banner | Invalid-amount message shows the raw value and "Not done" | Plain message without the input, in round 2 | Fixed (round 2) |

## Not reviewed / not fixed
- Screen readers and real devices were not used; contrast was judged from tokens and screenshots, not measured.
- Invoice, reconcile, categorise and settings screens were screenshotted but only checked for overflow (none found).
- `design/prototype/` was not changed; the CSS fixes are app-only, so the prototype is unaffected.

## Checks
Pint, Larastan, Pest (198 tests), browser e2e (28/28). Screenshots: `docs/screenshots/ux-review/`.

## Round 2

Method: axe-core (dev-only dependency of `e2e/`, WCAG 2.0/2.1/2.2 A and AA plus best-practice rules) over every reachable screen for all four demo roles at 375px and 1280px, light and dark (388 page loads per run); Playwright keyboard-only walkthrough; print-media emulation; computed-style contrast measurement; Playwright page-weight and layout-shift measurement. Scripts: `e2e/axe.mjs`, `keyboard.mjs`, `print.mjs`, `contrast.mjs`, `perf.mjs`. The first four now run in CI against the seeded demo data.

| Item | Result |
|---|---|
| Automated accessibility | Before: 96 critical nodes (invoice status filter used `aria-pressed` on links), 28 serious (sideways-scrolling tables not keyboard-focusable), 748 moderate (landmarks, heading order), 16 minor (empty table headers). After: 0 critical, 0 serious, 0 moderate, 0 minor in the final run (see Checks). Fixes: `aria-current` on filter links, scrollable table regions made focusable and labelled by script, empty headers given hidden text, synthetic-data notice and mobile top bar placed in landmarks, heading levels fixed on Reconcile and transaction detail. |
| Keyboard walkthrough | 13 checks pass: sign-in with MFA, skip link, visible focus on all 25 Home tab stops, Shift+Tab, no positive tabindex, cash-sale and cash-entry dialogs trap focus and restore it to the opener, capture and More sheets trap focus (new: they did not before) and restore focus, Home to Reports to export, Reconcile reachable. Native modal dialogs let Tab pass to the browser's own UI; that is expected and not a trap. |
| Print | Report tabs, statement, invoice, transactions, expenses, audit and recurring pages print without navigation chrome, horizontal overflow or clipped tables; only the active report tab prints; the synthetic-data notice is kept on paper (it was hidden before). 12/12 pages pass. PDF exports (server-rendered) were not changed. |
| Contrast | 6,110 text nodes and 132 form-field borders measured over 16 screens in light/dark at 375 and 1280px: 0 failures (4.5:1 text, 3:1 large text and field borders). Hover and disabled states were not sampled. |
| One-tap cash sale | "Record a cash sale" on Home (full-width primary button on phones): amount, what was sold, optional category; posts to the existing cash-entry path and validation (money in, cash drawer, today), so the audit entry, period lock and role check are unchanged. 6 new tests. |
| Invalid amount | The message no longer echoes the input: "Not a valid amount. Use numbers only, for example 1250 or 1,250.50." Tested. |
| Invoices, reconcile, categorise, settings | Screenshotted at 375 and 1280px, light and dark. Found and fixed: Reconcile approval row overflowed the viewport on phones. Team table scrolls sideways on phones (now a labelled, focusable region; a stacked-card layout would be better and is not done). |
| Performance | Measured on a 375px mobile profile, no throttling, php dev server without compression: heaviest pages are Transactions (65 kB, 6 requests), Invoices (61 kB) and Home (55 kB, 7 requests); CLS 0 on all 12 pages. Compressed size and real-network timing were not measured. No change needed. |
| Prototype | Home now shows a simulated "Record a cash sale" button (labelled simulated). The other fixes are app-only. |
| Swahili/other languages | The product has English only; nothing to review. |

Still open and why: real screen-reader testing (VoiceOver/NVDA), real low-end devices and real-network tests cannot be done here and have not been done; hover/disabled-state contrast not measured; Team and similar settings tables remain sideways-scrolling on phones; the Reports tab links use `role=tab` without tab panels (works, not ideal semantics).

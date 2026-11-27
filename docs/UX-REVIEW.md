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
| Low | Home | No one-tap "record a cash sale" from Home; cash entry lives on Transactions | Not changed (needs new behaviour) | Open |
| Low | Server error banner | Invalid-amount message shows the raw value and "Not done" | Not changed (shared exception handler) | Open |

## Not reviewed / not fixed
- Screen readers and real devices were not used; contrast was judged from tokens and screenshots, not measured.
- Invoice, reconcile, categorise and settings screens were screenshotted but only checked for overflow (none found).
- `design/prototype/` was not changed; the CSS fixes are app-only, so the prototype is unaffected.

## Checks
Pint, Larastan, Pest (198 tests), browser e2e (28/28). Screenshots: `docs/screenshots/ux-review/`.

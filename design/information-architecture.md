# Information architecture

## Sitemap
```mermaid
flowchart TD
  A[Sign in + two-step] --> O[Onboarding: business, accounts, first import]
  A --> H[Home]
  O --> H
  H --> R[Reconcile: Needs review / Unmatched / Matched]
  H --> C[Categorise queue]
  H --> T[Transactions: search, filters, detail drawer + history]
  H --> I[Import: choose, mapping, result]
  H --> V[Invoices: list, detail drawer, new, customer statement]
  H --> E[Expenses and receipts: capture]
  H --> P[Reports: cash flow, income and expenses, breakdown, outstanding, export]
  H --> Q[Ask BizLedger: answer + query + records]
  H --> S[Settings and controls]
  S --> S1[Business + categories]
  S --> S2[Team and roles]
  S --> S3[Periods and locks]
  S --> S4[Audit log]
  S --> S5[Import profiles]
  S --> S6[Security and privacy]
```
Global: business switcher, role view (prototype only), notifications, theme, global transaction search.

## Per-role navigation
| Destination | Owner | Accountant | Staff |
|---|---|---|---|
| Home | yes | yes | yes |
| Reconcile (approve) | yes | yes | view; approve disabled → "send to accountant" |
| Categorise | yes | yes | suggest only (changes refused with reason) |
| Transactions | yes | yes | yes |
| Import | yes | yes | hidden |
| Invoices | yes | yes | yes |
| Expenses & receipts / capture | yes | yes | yes |
| Reports + export | yes | yes | hidden |
| Ask BizLedger | yes | yes | yes |
| Settings (periods, audit, profiles) | yes | yes (no invites) | hidden |
| Invite people | yes | no | no |
| Lock/unlock period | yes | yes | no |

## Navigation models
- **Desktop ≥1024px:** left sidebar (10 items, badges for Reconcile and Categorise), top bar (business, search, role, notifications, theme).
- **Tablet 768–1023px:** sidebar hidden; top bar retained; content single column.
- **Mobile <768px:** top app bar (logo, business, bell, theme) + bottom tab bar: Home · Review (badge) · **Capture** (raised centre) · Invoices · More (sheet with the rest).

## Naming and labelling principles
Plain words for non-accountants ("Cash you have today", "Customers owe you", "Needs you"); accounting terms only in Reports with assumptions. Status always: icon + word. Money: `KES 1,234.00`, negatives with a true minus, tabular figures.

## Data model touchpoints (for Phase B)
Business → Accounts → Transactions (immutable imported fields; mutable: category, match status via audited events) · ImportBatch (file hash, mapping profile) · Invoice/Payment links · Receipt · Period (lock state) · AuditEvent (append-only) · User/Role per business.

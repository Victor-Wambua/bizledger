# Pilot plan
Status: **no pilot has been run.** Everything below is a plan; no result is claimed.

## Pilot guide and scope
4-6 weeks, 3-5 small businesses (a shop, a services firm, a contractor) plus 1-2 accountants, Nairobi/Kitengela area. Staging deployment only, per-business data-handling agreement and consent first (legal/privacy review of design/product-brief section 2.4 is a precondition). Real statements replace the synthetic layouts: collect one real M-Pesa and one bank export per business under the agreement to build verified profiles.

## Onboarding (about 60 minutes per business)
1. Create the business, accounts, opening balances (from the last statement). 2. Import 1-3 months; fix mapping if needed. 3. Categorise the queue (rules learn). 4. Close the oldest month with the accountant. 5. Show reconcile, invoices, capture. 6. Agree weekly 20-min check-in.

## Support workflow
Channel: shared WhatsApp/email inbox owned by the founder; P1 (cannot sign in, wrong totals) same day, P2 within 2 working days. Every report is logged with business, screen, steps; wrong-number reports are verified against the audit log and ledger before reply. Weekly triage; fixes to staging; no hot data edits (corrections via reversal).

## Success metrics (targets are hypotheses to test, not results)
| Metric | How measured |
|---|---|
| **Reconciliation time reduction** | Baseline week: owner/bookkeeper logs minutes to reconcile a month's statements the current way (stopwatch + diary, with an accountant observer for one session). Pilot: same task in BizLedger, timed from import to "Needs review = 0 / Unmatched resolved". Compare per business, same month-size band; report median and range, state sample size. Cannot be claimed without this data. |
| Match accuracy | % of proposals approved unchanged vs rejected; false-positive rate from "Not a match" + undos (from audit log) |
| Auto-resolved share | lines resolved by rule/transfer vs manual |
| Import success | files imported without manual mapping; failed-row rate |
| Report trust | accountant spot-check: report totals vs own workings, discrepancies found |
| Weekly active use, invoices matched, receipts captured | product events/audit log |
| Satisfaction | 5-question survey at weeks 2 and 5 + interview |

## Feedback collection
Weekly check-in notes, in-app issue log (email), end interview, screen recording only with consent.

## Risk register
| Risk | L | I | Mitigation |
|---|---|---|---|
| Real statement layouts differ from synthetic ones | H | H | collect real samples first; mapping UI; profiles |
| Wrong match approved | M | H | explainable scores, never auto-confirm, undo-by-reversal, audit |
| Data protection/privacy breach | L | H | counsel review, minimal data, staging with TLS, no real data before agreement |
| Users expect bank/M-Pesa live feeds | H | M | set expectations: file import only |
| Accountants distrust estimates | M | M | explicit assumptions, drill-down to records |
| Lost authenticator + recovery codes (no self-service reset) | M | M | define an identity-verified manual reset procedure with the founder before pilot; remind users to store recovery codes |
| Scope creep to VAT/payroll | M | M | out of scope, documented |
| Founder-only support capacity | M | M | small cohort, response SLAs |

## Business model / commercial plan (from product spec)
Free individual plan (limited imports); paid small-business plan (per business/month); accountant plan (multi-client dashboard, discounted); multi-business tier; enterprise financial intelligence; API licensing. Pricing is not set: test willingness to pay in the pilot (Van Westendorp style questions, no invented price points here). Costs to model: hosting, support time, SMS/email if added.

## Impact metrics (to be measured, not claimed)
Hours of bookkeeping saved per business per month; share of businesses with a month-end cash position within 2 days; invoices collected earlier (days-to-payment before vs after); share of expenses with receipts; accountant time per client. Report as pilot observations with sample sizes, never as population statistics.

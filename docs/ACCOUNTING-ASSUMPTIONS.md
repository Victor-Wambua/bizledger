# Accounting assumptions
1. **Cash basis.** Income = money received, expense = money paid, on transaction date. Unpaid invoices are not income; they appear in Outstanding.
2. **Profit estimate** = income - expenses. No VAT, depreciation, stock valuation, accruals, tax, owner equity. It is an estimate, not statutory accounts, and is labelled so in the UI, exports and assistant.
3. **Transfers** between own accounts (auto-linked: opposite equal amounts, different accounts, within 3 days; or linked manually) are excluded from income/expense and net to zero.
4. **Reversals** reduce the side (income or expense) of the line they reverse; a correction = reversal + replacement, so totals move by the delta. A reversal is dated in the open period when the original is in a closed one.
5. **Cash today** = account opening balances + all ledger rows to date (including reversals).
6. **Invoice outstanding** = total - net allocations; drafts and void invoices owe nothing; "overdue" is derived (sent/part-paid and due date passed).
7. **Single currency per business** (set at creation); no FX.
8. **Rule-resolved lines:** a routine line categorised by a user-visible rule, with no invoice/receipt/duplicate candidate, is marked matched with a labelled `auto: rule` match record (undoable). Everything else needs a person.

## Reconciliation score (0-100; proposals >= 50; bands high >= 85, medium >= 65)
Invoice: amount 40 (exact) / 20 (part payment) / 0; invoice number in text 30; payer name similarity up to 20 (token match, 1 typo tolerated for words >= 5 letters); date 10 (not before issue; 4 if > 14 days after due). Expense: amount 40, date 20/15/8 (same / <=2 / <=5 days), vendor name 30, shared reference 10. Duplicate: amount 40, same day 25, same payee text 25, different reference 10 (flag only; may be a genuine second payment). Golden tests pin these weights. Weights are judgement, not validated on real data.

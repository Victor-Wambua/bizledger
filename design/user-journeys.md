# User journeys

Personas (fictional, synthetic): **Njeri**, owner of a hardware shop in Kitengela; Android phone, M-Pesa till, one bank account. **Peter**, her part-time accountant, works on a laptop monthly. **Esther**, shop assistant.

## J1 First-time setup (Njeri, phone or laptop)
1. Create a business: name, type, currency (KES) → 2. choose where money sits (M-Pesa, bank, cash) → 3. import first statement or skip.
Success: lands on Home with a cash figure within ~5 minutes. Errors: empty name/type, no account chosen (prototype: validated). Edge: skip import → Home shows empty state with "Import a first statement".

## J2 Import a statement (Peter)
Choose file → layout recognised (profile suggested) → check mapping (Date + an amount mapped, else blocked with reason) → loading → result: new / duplicates kept & flagged / failed shown / missing info. Re-importing the same file is **blocked** with the batch number. Unsupported or oversized file → clear rejection, nothing imported. Batch is reversible by voiding, never deletion.

## J3 Reconcile (Peter on desktop; Njeri on phone)
Home "Needs you" → Reconcile → pick a line → compare statement line vs candidate evidence with plain reasons (✓ / ! / ×) → Approve / Not a match / Ask accountant (Staff: send for approval). Undo for 8 s; every decision audited. Unmatched lines: record as cash sale, owner top-up, link to an invoice, or ask. Suspected duplicates: confirm genuine second payment or flag; neither record deleted. Keyboard J/K/A/R on desktop.

## J4 Categorise (Njeri, commuting)
Swipe-style card: suggestion with the rule that produced it. Right = accept, left = skip, 1–4 choose, Z undo. "More categories" for the long tail. Locked-period items are refused with an explanation.

## J5 Capture a receipt (Njeri, shop floor)
Centre tab-bar camera → photo (simulated) → fields pre-filled, must be confirmed → validated save → system proposes the payment it belongs to (appears in Reconcile).

## J6 Invoice and get paid (Njeri/Esther)
New invoice (validated) → draft → send (simulated) → customer pays by bank/M-Pesa → payment shows in Reconcile → approve → invoice moves to part-paid/paid; shortfall stays outstanding (never written off silently). Customer statement available.

## J7 Ask a question (Njeri)
"Which customers owe me money?" → answer with figure → expand "records behind this": query text + exact rows → tap a transaction to open it. Unknown question → no number, offers what can be answered.

## J8 Month close (Peter)
Reports (Open period) reconcile to N transactions → check assumptions → export CSV → Settings → Periods → Lock (warns if unreconciled lines remain). Later change requires **Unlock with written reason**, recorded in the audit log.

## J9 Control & trust (Owner)
Invite people with roles; view append-only audit log (who, when, before→after); two-step sign-in status; switch businesses (data fully separate); data export/deletion request (simulated).

## Error/edge states covered
Wrong password; bad two-step code; invalid forms; duplicate import; unsupported file; locked-period edit; Staff blocked from approving/reports; empty business; empty search; all-caught-up lists; loading skeleton; error and success toasts.

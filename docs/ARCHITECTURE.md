# Architecture
Modular monolith, Laravel 13 on PHP 8.4. Stack follows the studio recommendation with no deviations; the only choices beyond it: dompdf (PDF), PhpSpreadsheet (Excel read/write), no JS framework (vanilla JS, as the design prototype).

## Layers
- `app/Support/Money` integer minor units, string-based parse/format, largest-remainder allocate.
- `app/Tenancy`: `CurrentBusiness` (singleton: tenant, user, role, read-only flag), `BusinessScope` (global scope, **fails closed**: no tenant = `1=0`), `BelongsToBusiness` trait (sets `business_id`, refuses cross-tenant writes and `business_id` changes). Every business-owned table/model uses it; a test enumerates models and tables with `business_id` to keep this exhaustive.
- `config/roles.php`: single permission matrix (owner, accountant, bookkeeper, viewer) used by services (authoritative), controllers and views.
- Services (`app/Services`): `TransactionService`, `PeriodService`, `ImportEngine` (+`FileReader`, `RowParser`, `StatementFormats`), `Categoriser`, `TransferDetector`, `RecurringDetector`, `MissingInfoDetector`, `Recon\Scorer`/`ReconciliationService`, `InvoiceService`, `ExpenseService`/`ReceiptStorage`, `Reports\ReportService`, `Assistant\AssistantEngine`, `ExportService`, `BusinessService`, `AuditService`.
- HTTP: `ResolveBusiness` middleware (route `/b/{business}`, membership or 404, runs before model binding so scoped binding works), `AuthenticateApiToken` (hashed bearer tokens, per-business, role-limited, read-only flag).

## Integrity model
Transactions are append-only for financial fields (model guard throws; no deletes anywhere via `NoDelete`). Corrections = reversal + replacement rows (`reverses_id`, `replaces_id`). Metadata that may change (category, recon_state, transfer_group) changes only through audited services. Invoice payments are append-only allocations (undo = negative row). `audit_logs` is append-only (who, when, before/after, reason). Period locks block every mutation dated in a closed month; reopen needs a reason and owner approval.

## Data flow
file -> `FileReader` (CSV/XLSX) -> header detection (`StatementFormats`) -> `RowParser` (mapping profile) -> fingerprint (account|date|amount|text|ref|ordinal) -> duplicate skip -> rules categorisation -> chunked insert -> transfer detection -> audit. Reconciliation: `scan()` scores candidates (invoices for money-in, expenses for money-out, duplicates) and stores proposals; people confirm/reject/undo.

## Schema
One migration `2026_11_27_000001_create_ledger_tables.php` (portable types, integer money, indexes on FKs). Postgres config shipped (compose) but **not run**; SQL used is portable (CASE, GROUP BY, LIKE; note LIKE is case-sensitive on Postgres, so text search would need ILIKE there).

## Assistant
Deterministic intent -> Eloquent/SQL. Output: sentence, SQL (`toRawSql`), records. Forecasts/advice/hypotheticals refused. Optional `Phraser` interface; default `NullPhraser`; `GuardedPhraser` rejects any output whose numbers differ from the computed sentence. No LLM adapter is bundled and none is called in tests.

## Not built
TOTP MFA, PDF statement parsing, email delivery, real accounting-software integrations, VAT. See KNOWN-LIMITATIONS.

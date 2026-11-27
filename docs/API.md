# API
Base `/api/v1`, bearer token (Settings > API tokens; shown once, only a SHA-256 hash stored). Spec: `docs/openapi.yaml` (also served at `/api/v1/openapi.yaml`); a test asserts every route is documented.
Money = integer minor units. Errors: JSON `{error,message}`; 401 bad token, 403 not permitted, 422 validation/business rule, 423 period closed, 429 rate limit (120/min).
Endpoints: `GET business, accounts, transactions, invoices, reports/cash-flow, reports/income-expense`; `POST transactions/cash, invoices, assistant`.
A "read" token can never write; a token is never more powerful than its user's role in that business.
```
curl -H "Authorization: Bearer bl_..." "http://localhost:4341/api/v1/transactions?month=2026-11"
```
Not built: webhooks, OAuth, API licensing/billing, accounting-software connectors (none are officially supported without partner agreements).

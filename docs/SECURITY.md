# Security
Checks run (see ACCEPTANCE-REPORT for results): Pest security tests, Larastan level 5, `composer audit` and `npm audit` (0 advisories on 2026-11-27), Pint. **No external penetration test or professional review has been done. No compliance claim is made** (including Kenya Data Protection Act 2019; counsel review is needed before real data).

| Area | Control | Evidence |
|---|---|---|
| Tenant isolation | Global scope fail-closed; `business_id` immutable; membership-or-404; per-model matrix tests; HTTP cross-tenant 404s; API tokens bound to one business | `TenantIsolationTest` |
| AuthN | Laravel session auth, bcrypt, password >=10 chars with letters+numbers, login throttle (10/min, tested 429), session regeneration | `WebAndRbacTest` |
| AuthZ | Role matrix enforced in services and routes; read-only API tokens; token role = creating user's role | `WebAndRbacTest`, `ApiAndExportTest`, golden recon |
| CSRF/XSS | CSRF middleware + test that every POST form has `@csrf`; Blade escaping everywhere (no `{!! !!}` on user data); export formula-injection neutralised | tests |
| SQLi | Eloquent/bindings only; LIKE wildcards escaped | code review |
| Uploads | Receipts: magic-byte MIME (finfo), JPEG/PNG/PDF only, 5 MB cap, images re-encoded via GD (strips metadata), PDFs with JavaScript refused, random names on a private disk, served only via authorised route with nosniff. Statements: type/size checks, stored privately and deleted after import | `InvoicesAndExpensesTest` |
| API | Hashed (sha256) bearer tokens, shown once, revocable, 120 req/min | tests |
| Audit | Append-only log; period/role/token/export events | tests |
| Secrets | `.env` only; `.env.example` has none | - |

## Gaps (not met)
- **No TOTP MFA** for privileged users (studio standard asks for it). Outstanding.
- No encryption at rest of sensitive fields beyond disk/database-level (deployment concern); no field-level encryption.
- No account lockout beyond rate limit, no email verification, no password reset flow (no mail configured).
- CSP header not set; nginx sample sets nosniff/frame/referrer headers only.
- Upload malware scanning absent.
- Data export/deletion self-service for privacy rights not built.
- Postgres/TLS configuration untested.

# Security
Checks run (see ACCEPTANCE-REPORT for results): Pest security tests, Larastan level 5, `composer audit` and `npm audit` (0 advisories on 2026-11-27), Pint. **No external penetration test or professional review has been done. No compliance claim is made** (including Kenya Data Protection Act 2019; counsel review is needed before real data).

| Area | Control | Evidence |
|---|---|---|
| Tenant isolation | Global scope fail-closed; `business_id` immutable; membership-or-404; per-model matrix tests; HTTP cross-tenant 404s; API tokens bound to one business | `TenantIsolationTest` |
| AuthN | Laravel session auth, bcrypt, password >=10 chars with letters+numbers, login throttle (10/min, tested 429), session regeneration | `WebAndRbacTest` |
| MFA | TOTP (RFC 6238; vectors for SHA-1/256/512 tested) with server-side inline-SVG QR (no CDN), secret encrypted at rest, +-1 step window, replay protection (step must increase), 8 hashed single-use recovery codes, lockout after 5 wrong codes (15 min) plus route throttle. **Mandatory for owners and accountants** (the roles that approve, lock and reopen periods): the `mfa` middleware sends them to setup and blocks every app route (HTML 302 / JSON 403) until enrolled and, for enrolled users, until the challenge is passed in the session. Privileged users cannot turn it off; others may opt in/out. | `MfaTest` (12 tests) |
| Approvals | Second-person approvals: bookkeeper matches (accountant/owner), period reopen (owner, reason), corrections over KES 100,000 by non-owners (owner). All audited with reasons; cross-tenant 404 | `ApprovalsTest` |
| AuthZ | Role matrix enforced in services and routes; read-only API tokens; token role = creating user's role | `WebAndRbacTest`, `ApiAndExportTest`, golden recon |
| CSRF/XSS | CSRF middleware + test that every POST form has `@csrf`; Blade escaping everywhere (no `{!! !!}` on user data); export formula-injection neutralised | tests |
| SQLi | Eloquent/bindings only; LIKE wildcards escaped | code review |
| Uploads | Receipts: magic-byte MIME (finfo), JPEG/PNG/PDF only, 5 MB cap, images re-encoded via GD (strips metadata), PDFs with JavaScript refused, random names on a private disk, served only via authorised route with nosniff. Statements: type/size checks, stored privately and deleted after import | `InvoicesAndExpensesTest` |
| API | Hashed (sha256) bearer tokens, shown once, revocable, 120 req/min | tests |
| Audit | Append-only log; period/role/token/export events | tests |
| Secrets | `.env` only; `.env.example` has none | - |

## Gaps (not met)
- MFA caveats: no SMS/WebAuthn, no admin reset flow for a user who loses both phone and recovery codes (needs a documented manual identity-verified procedure before a pilot); the TOTP secret is encrypted with the app key, so key rotation needs a re-enrolment plan; API tokens are created only from an MFA-passed session but bearer tokens themselves are single-factor.
- No encryption at rest of sensitive fields beyond disk/database-level (deployment concern); no field-level encryption.
- No account lockout beyond rate limit, no email verification, no password reset flow (no mail configured).
- CSP header not set; nginx sample sets nosniff/frame/referrer headers only.
- Upload malware scanning absent.
- Data export/deletion self-service for privacy rights not built.
- Postgres/TLS configuration untested.

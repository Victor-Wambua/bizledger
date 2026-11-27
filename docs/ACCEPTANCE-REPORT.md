# Acceptance report (2026-11-27)
Scale: **Met** / **Partial** / **Not met**. Evidence is an executed test or check; "not claimed" where no measurement exists. Not production ready.

Executed: `vendor/bin/pest` 196 passed (3,388 assertions, ~45 s) incl. tenant matrix, money, imports, duplicates, golden reconciliation, period locks, report-reconciles property tests (25+21 random ledgers), assistant traceability, API, exports, 10k perf; `pint --test` pass; `phpstan` level 5: no errors; `composer audit` and `npm audit`: 0 advisories; Playwright e2e `e2e/flow.mjs` 28/28 (0 console errors; includes MFA enrolment, recovery-code single use, approvals); 50+ real-app screenshots in `docs/screenshots` with side-by-side `compare-*`. Coverage: **not measured** (no driver; none installed).

## Product acceptance list
| Item | Status | Evidence |
|---|---|---|
| Businesses created (multiple), invitations, roles, periods, currency | Met | WebAndRbacTest (onboarding, multi-business, invite token, last-owner guard), PeriodLockTest |
| Multiple formats imported (>=3 documented) | Met (synthetic layouts) | ImportFormatsTest, docs/IMPORT-FORMATS.md; real-bank verification outstanding; PDF Not met |
| Normalised | Met | amounts/dates/encodings tests; raw row kept |
| Duplicate imports prevented | Met | DuplicatePreventionTest, e2e steps 5-6 |
| Reconciliation works (states, manual review, undo by reversal) | Met | ReconciliationGoldenTest, e2e 9-12 |
| Invoices matched to payments (incl. partial) | Met | golden tests, e2e 11 |
| Reports reconcile to underlying transactions | Met | ReportsReconcileTest property tests, e2e 13 |
| Assistant answers traceable, deterministic, refuses | Met | AssistantTest, e2e 15 |
| Export works (CSV/Excel/PDF) | Met | ApiAndExportTest, e2e 16-17 |
| Access isolated between businesses | Met | TenantIsolationTest (exhaustive guard) |
| Changes audited | Met | audit tests; append-only |
| Users can correct categorisation | Met | ProcessingTest, e2e 8 |
| Role-based approvals | Met | Approvals page; bookkeeper matches, period reopen (owner), corrections over KES 100,000 (owner), reasons + audit; ApprovalsTest, e2e |
| Recurring detection, missing-info, transfers | Met (recurring page added beyond design) | ProcessingTest |
| Cash entry | Met | ProcessingTest |
| Accounting-software integrations | Not met | none officially supported/available; documented |

## MVP success
| Item | Status | Evidence |
|---|---|---|
| >=3 documented formats | Met (synthetic) | IMPORT-FORMATS |
| Accurate totals / reproducible reports | Met | property + golden tests |
| Functional reconciliation | Met | above |
| Import 10,000 test transactions, measured time | Met | docs/perf-result.json: 0.29 s import, 0.32 s match scan (SQLite, PHP 8.4); not tested on Postgres |
| No cross-business exposure | Met | tenant tests; no external review |
| Manual reconciliation time reduction | Not met: not demonstrated (needs a real pilot, PILOT.md) |

## Universal list
| Criterion | Status | Evidence / gap |
|---|---|---|
| Critical journeys work | Met | e2e 28/28 |
| Data persists | Met | DB-backed; tests |
| Business logic tested | Met | 196 tests; coverage % not measured |
| AuthN + AuthZ | Met (MVP level) | session auth, RBAC, token scopes, TOTP MFA mandatory for owner/accountant (MfaTest: RFC vectors, lockout, throttle, replay, single-use recovery codes, routes blocked until satisfied); no lost-device reset flow, no WebAuthn |
| Critical data protected | Partial | tenant isolation, private receipts, hashed tokens; no field encryption/at-rest config, no pen test |
| Error handling | Met | domain errors -> messages/JSON codes; tested |
| Reports from actual data | Met | |
| APIs documented | Met | openapi.yaml, route-coverage test |
| Tests executed | Met | counts above |
| No unresolved critical security issues | Partial | none known from checks run; no external review or pen test, so not asserted |
| Deployable to staging | Partial | Dockerfile/compose/nginx/CI written; **never built/run** |
| Docs complete | Met | docs/ |
| Known limitations disclosed | Met | KNOWN-LIMITATIONS |
| Pilot plan exists | Met | PILOT.md |
| Business + impact metrics defined | Met | PILOT.md (targets, not results) |

## Design fidelity
Tokens reused verbatim; screens built from screen-specifications (home, reconcile, categorise, transactions, import, invoices, expenses, reports, assistant, settings), mobile tab bar + capture sheet + list-to-detail, light/dark. Deviations: no notifications bell, no Z-undo key, no demo-state switcher, duplicate rows skipped-and-listed, Staff role split into bookkeeper/viewer, added recurring page. See compare-*.png.

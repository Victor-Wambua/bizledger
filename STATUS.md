# BizLedger STATUS
Phase A (design): complete. Phase B (build): **MVP built; staging/pilot-ready candidate, not production ready.**
- App: Laravel 13 / PHP 8.4 / SQLite dev. Run: see README (`php -S localhost:4341 -t public server.php`).
- Tests: 196 Pest tests (3,388 assertions) pass; Pint, Larastan level 5, composer audit, npm audit clean; browser e2e 28/28 (desktop journey incl. MFA enrolment, approvals, recovery code, + mobile). 10,000-row import measured 0.3-0.6 s on SQLite. Coverage % NOT measured (no driver).
- Screenshots: docs/screenshots (desktop+mobile, light+dark, compare-* vs design).
- MFA (TOTP) mandatory for owner/accountant and an Approvals queue are built (see docs/SECURITY.md).
- Not built / outstanding: PDF statements, email delivery, real integrations, VAT, pilot. Docker/compose/CI written, never run. See docs/KNOWN-LIMITATIONS.md and docs/ACCEPTANCE-REPORT.md.
- Nothing pushed, nothing deployed.

# BizLedger

Financial intelligence for small businesses (Kenya first): import bank, mobile-money and cash records, reconcile them to invoices and receipts, and see cash position, profit estimates and what customers owe, with every figure traceable to records. Not a bank, lender or payment processor. **Staging/pilot build; not production ready.** See `docs/KNOWN-LIMITATIONS.md`.

Stack: Laravel 13 / PHP 8.4, SQLite (dev/test) with Postgres-portable migrations, Blade + vanilla JS via Vite (no CDN), Pest, Pint, Larastan.

## Run locally
```
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate:fresh --seed --seeder=DemoDataSeeder
php -S localhost:4341 -t public server.php        # http://localhost:4341
```
Demo logins (synthetic data, password `demo-password-123`): `owner@`, `accountant@`, `bookkeeper@`, `viewer@demo.bizledger.test`.

## Checks
```
vendor/bin/pest                                  # full suite incl. perf (10,000-row import)
vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G
composer audit && npm audit
cd e2e && npm i && node flow.mjs                 # browser journey (server on :4341, empty DB)
node e2e/shots.mjs                               # screenshots into docs/screenshots (demo DB)
cd e2e && node axe.mjs && node keyboard.mjs && node print.mjs && node contrast.mjs   # a11y, keyboard, print, contrast (demo DB; node perf.mjs measures weight/CLS)
```
Docs: `docs/` (ARCHITECTURE, SECURITY, API + openapi.yaml, DEPLOYMENT, IMPORT-FORMATS, ACCOUNTING-ASSUMPTIONS, USER-GUIDE, PILOT, KNOWN-LIMITATIONS, ACCEPTANCE-REPORT). Design package: `design/`.

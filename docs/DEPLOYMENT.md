# Deployment (staging only)
Nothing has been deployed. Files: `Dockerfile`, `docker-compose.yml` (Postgres 16), `deploy/nginx.conf`, `.github/workflows/ci.yml`. **None of Docker, compose or CI were built or run on the dev machine (no Docker, no Postgres, nothing pushed).** Treat them as untested starting points.

1. `APP_KEY=$(php artisan key:generate --show) DB_PASSWORD=... docker compose up --build` (staging host).
2. Required env: `APP_ENV=staging`, `APP_DEBUG=false`, `APP_KEY`, `DB_*`, `SESSION_SECURE_COOKIE=true`; terminate TLS in front (HSTS at the proxy).
3. Health: `GET /health` (DB + storage) and `/up`.
4. Do not seed the demo data on a staging database that will hold real pilot data.

## Backup and restore
- Database: nightly `pg_dump -Fc bizledger > bizledger-$(date +%F).dump`; restore `pg_restore -c -d bizledger file.dump`. SQLite dev: copy `database/database.sqlite` while idle.
- Receipts/private files: back up the `storage/app/private` volume with the DB dump (same timestamp); restore both together.
- Test restores quarterly into a scratch database and run `php artisan migrate:status` + `/health`.
- Not tested here: PITR, encrypted backups, off-site copy.

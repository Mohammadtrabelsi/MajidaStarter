#!/usr/bin/env bash
# Boots an isolated copy of the app for the Playwright suite: a throwaway
# SQLite database seeded with the admin user, served on E2E_PORT (default 8001).
set -euo pipefail
cd "$(dirname "$0")/../.."

[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force >/dev/null

DB="$PWD/storage/e2e.sqlite"
rm -f "$DB" && touch "$DB"

export APP_ENV=local APP_DEBUG=true
export DB_CONNECTION=sqlite DB_DATABASE="$DB"
export SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=array
export ADMIN_EMAIL=admin@e2e.test ADMIN_PASSWORD=password-e2e-123

php artisan migrate:fresh --seed --seeder=AdminUserSeeder --force
exec php artisan serve --host=127.0.0.1 --port="${E2E_PORT:-8001}"

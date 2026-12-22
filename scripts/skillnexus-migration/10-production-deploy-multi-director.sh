#!/usr/bin/env bash
set -euo pipefail

APP_ROOT="${APP_ROOT:-$HOME/skillnexus_restore/fieldtrack}"
BACKEND="$APP_ROOT/Backend"
BRANCH="${BRANCH:-migration/skillnexus-cloud}"

cd "$APP_ROOT"
echo "==> Current commit before pull:"
git rev-parse HEAD
git status -sb

echo "==> Pull $BRANCH"
git fetch origin "$BRANCH"
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"

echo "==> Deployed commit:"
git rev-parse HEAD

cd "$BACKEND"
echo "==> Composer install"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Migrate"
php artisan migrate --force

echo "==> Cache"
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache 2>/dev/null || true

echo "==> Queue restart"
php artisan queue:restart

echo "==> Health"
curl -sS -o /dev/null -w "HTTP %{http_code}\n" https://skillnexus.codevizor.com/up || true

echo "==> Director reconciliation dry-run (read-only)"
php artisan expenses:reconcile-director-approvals
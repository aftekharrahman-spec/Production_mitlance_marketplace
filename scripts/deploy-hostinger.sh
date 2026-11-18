#!/usr/bin/env bash
# ==============================================================================
# Mitlance Marketplace — Hostinger Production Zero-Downtime SSH Deploy Script
# Usage on Hostinger SSH:
#   bash scripts/deploy-hostinger.sh
# ==============================================================================
set -euo pipefail

APP_DIR="${TARGET_DIR:-$(pwd)}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
BRANCH="${DEPLOY_BRANCH:-main}"

echo "================================================================"
echo "🚀 Starting Mitlance Production Deployment on Hostinger"
echo "📂 Directory : ${APP_DIR}"
echo "🌿 Branch    : ${BRANCH}"
echo "🐘 PHP Binary: ${PHP_BIN}"
echo "================================================================"

cd "${APP_DIR}"

# 1. Enter brief maintenance mode (renders 503 with Retry-After: 15s)
${PHP_BIN} artisan down --retry=15 || true

trap '${PHP_BIN} artisan up || true' EXIT

# 2. Pull latest code from GitHub
echo "==> Pulling latest code from origin/${BRANCH}..."
git fetch origin "${BRANCH}"
git reset --hard "origin/${BRANCH}"

COMMIT_SHA="$(git rev-parse --short HEAD || echo 'HEAD')"
COMMIT_MSG="$(git log -1 --pretty=%B | head -n 1 || echo 'Hostinger SSH deployment')"

# 3. Install production Composer dependencies
echo "==> Installing production Composer packages..."
rm -f bootstrap/cache/*.php
${COMPOSER_BIN} install --no-dev --prefer-dist --optimize-autoloader --no-interaction

# 4. Run database migrations (automatically creates any new tables/columns), seed defaults, clear caches, and verify health
echo "==> Running database migrations & platform health verification..."
${PHP_BIN} artisan migrate --force
${PHP_BIN} artisan db:seed --class='Database\Seeders\ReferenceDataSeeder' --force
${PHP_BIN} artisan db:seed --class='Database\Seeders\StarterAccountsSeeder' --force
${PHP_BIN} artisan deploy:run \
    --source="cli" \
    --branch="${BRANCH}" \
    --commit="${COMMIT_SHA}" \
    --message="${COMMIT_MSG}" \
    --actor="$(whoami)"

# 5. Warm production caches & ensure public storage symlink
echo "==> Warming production caches..."
${PHP_BIN} artisan storage:link --force || true
${PHP_BIN} artisan config:cache
${PHP_BIN} artisan route:cache
${PHP_BIN} artisan view:cache
${PHP_BIN} artisan queue:restart

# 6. Bring application back online
${PHP_BIN} artisan up

echo "================================================================"
echo "✅ Mitlance Deployment Complete (${COMMIT_SHA})!"
echo "================================================================"

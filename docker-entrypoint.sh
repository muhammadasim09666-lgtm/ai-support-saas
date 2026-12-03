#!/bin/bash
# Day 27 — container entrypoint (single-service $0 setup).
#
# Order matters: migrations and config caching read the env, so
# APP_URL is resolved FIRST. The queue worker runs in the
# background of this same container — if it dies, nothing restarts
# it (no supervisor on the free tier); see docs/DEPLOYMENT.md.
#
# This script never builds assets and never runs `storage:link`:
# assets are built in the Dockerfile, and the app never serves
# files over HTTP (Day 24: local disk `serve: false`).
set -e

# Render sets $PORT; Apache must listen on it (default 80).
PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:${PORT}>/" /etc/apache2/sites-enabled/000-default.conf

# APP_URL: Render provides RENDER_EXTERNAL_URL on every deploy.
# Use it unless APP_URL was set explicitly in the dashboard —
# without a correct APP_URL, signed URLs and redirects break.
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost}}"

# SQLite file + writable dirs. Laravel will not create the
# database file itself, so touch it when missing. The file lives
# on the container's ephemeral disk — see docs/DEPLOYMENT.md.
mkdir -p database storage/app/private storage/framework/cache \
    storage/framework/sessions storage/framework/views storage/logs \
    bootstrap/cache
[ -f database/database.sqlite ] || touch database/database.sqlite

php artisan migrate --force

# Cache config/routes/views now that the env is final. These must
# succeed — a failure here fails the deploy instead of serving a
# half-configured app.
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Queue worker: without it, uploads sit at pending/processing
# forever (Day 11). Backgrounded in this container; see the
# separate-worker alternative in docs/DEPLOYMENT.md.
php artisan queue:work --sleep=3 --tries=3 --timeout=120 &

exec apache2-foreground

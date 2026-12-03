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

# One-off commands (e.g. `docker run --rm <image> php artisan
# key:generate --show`) run instead of the server, like the base
# image's entrypoint does — otherwise they silently start Apache.
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

# Render sets $PORT; Apache must listen on it (default 80).
PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:${PORT}>/" /etc/apache2/sites-enabled/000-default.conf

# DocumentRoot: the php:8.3-apache base image applies
# $APACHE_DOCUMENT_ROOT in its own entrypoint, which this script
# replaces — so apply it here. Without this, Apache serves
# /var/www/html (no index.php there) and every Laravel route 404s.
: "${APACHE_DOCUMENT_ROOT:=/var/www/html/public}"
sed -ri -e "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-enabled/000-default.conf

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

# The entrypoint runs as root, so the SQLite file it touches is
# root-owned — but Apache runs as www-data and must write to it
# (sessions live in the database). Without this chown, a fresh
# volume gives "attempt to write a readonly database" on every
# page. Ownership persists in the volume, so this only matters
# on a fresh volume — but it must run every start, because the
# file is created on the first start.
chown -R www-data:www-data database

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

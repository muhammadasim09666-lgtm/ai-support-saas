# Day 27 — production image for AI Support SaaS.
#
# Multi-stage: Node builds the Vite/Inertia assets, PHP + Apache
# serves the app. No build step is skipped: public/build is
# git-ignored, so the image MUST build the assets itself.
#
# Built on the VPS deploy 2026-12-03 (Hostinger, Docker + Traefik):
# the first build found two defects, both fixed in the repo —
# missing libxml2-dev (Dockerfile) and the entrypoint never
# applying APACHE_DOCUMENT_ROOT — see docs/DEPLOYMENT.md.

# ---- Stage 1: frontend assets ------------------------------------
FROM node:22-bookworm-slim AS assets

WORKDIR /app

# Install dependencies first (layer cache), then build.
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run build

# ---- Stage 2: PHP + Apache ---------------------------------------
FROM php:8.3-apache

# System packages: git + unzip (Composer), libraries for the PHP
# extensions, and poppler-utils — PDF text extraction NEEDS the
# `pdftotext` binary; without it every PDF upload fails in
# production (see DocumentTextExtractor, Day 12).
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
        libicu-dev \
        libonig-dev \
        libsqlite3-dev \
        libxml2-dev \
        poppler-utils \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_sqlite \
        mbstring \
        xml \
        zip \
        bcmath \
        intl \
        opcache \
    && docker-php-ext-enable opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Composer from the official image (no installer script).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Production PHP settings. The dev server's php.ini caps uploads at
# 2M / 8M, but the app allows 10 MB PDFs (Day 10) — the image must
# raise the limits itself. OPcache validates no timestamps: code
# only changes on redeploy, and a redeploy restarts the container.
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

WORKDIR /var/www/html

# Application code (see .dockerignore for what is left out:
# vendor, node_modules, .env, the SQLite file, logs, tests).
COPY . .

# Built assets from stage 1. The entrypoint never builds assets.
COPY --from=assets /app/public/build ./public/build

# PHP dependencies (production only) + writable dirs for www-data.
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    # Apache must honour Laravel's public/.htaccess (pretty URLs).
    # Only the /var/www/ block — not the root <Directory /> block.
    && sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf

# The entrypoint migrates, caches config/routes/views, starts the
# queue worker in the background, then serves Apache in foreground.
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]

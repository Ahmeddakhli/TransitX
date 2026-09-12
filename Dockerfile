# TransitX production image.
#
# Multi-stage: assets are built with Node, then discarded — the runtime image
# carries no Node toolchain and no source maps.
#
# One image serves all three roles (web, queue worker, scheduler); the command
# differs, the build does not. That guarantees the worker runs exactly the code
# the web tier is running, which is the usual source of "it works on web but
# the job fails".

# ── Stage 1: front-end assets ───────────────────────────────────────────
FROM node:20-alpine AS assets

WORKDIR /build

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js vite-module-loader.js ./
COPY resources ./resources
COPY Modules ./Modules
RUN npm run build


# ── Stage 2: PHP dependencies ───────────────────────────────────────────
FROM composer:2 AS vendor

WORKDIR /build

COPY composer.json composer.lock ./
# Modules are referenced by the autoloader, so they must be present before
# composer resolves PSR-4 paths.
COPY Modules ./Modules

RUN composer install \
      --no-dev \
      --no-scripts \
      --no-interaction \
      --prefer-dist \
      --optimize-autoloader


# ── Stage 3: runtime ────────────────────────────────────────────────────
FROM php:8.4-fpm-alpine AS runtime

# pdo_pgsql: PostgreSQL is the production database (SQLite is a test-only
# convenience). intl/gd/zip are required by the reporting and media paths.
RUN apk add --no-cache \
        postgresql-dev icu-dev libzip-dev freetype-dev libjpeg-turbo-dev libpng-dev \
        nginx supervisor postgresql16-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd opcache bcmath \
    && apk del postgresql-dev icu-dev libzip-dev \
    && rm -rf /var/cache/apk/*

# Redis for cache, sessions, queues and Horizon.
RUN apk add --no-cache --virtual .build-deps autoconf g++ make \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

WORKDIR /var/www/html

COPY --from=vendor /build/vendor ./vendor
COPY . .
COPY --from=assets /build/public/build ./public/build

COPY docker/production/php.ini /usr/local/etc/php/conf.d/transitx.ini
COPY docker/production/nginx.conf /etc/nginx/nginx.conf
COPY docker/production/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/production/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

# php-fpm runs as www-data; only these two trees are ever written to.
RUN mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 8080

# Fails the container if the app cannot boot, so an orchestrator replaces it
# rather than routing traffic to a broken instance.
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["entrypoint"]
CMD ["web"]

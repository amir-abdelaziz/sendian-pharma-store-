# Sendian pharma store — production image (web server + queue worker + scheduler in one container).
# Used by Railway (railway.json) and works with any Docker host.

# ---------- PHP runtime with the extensions the app needs
FROM php:8.3-apache AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev unzip postgresql postgresql-client \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip gd opcache pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-sendian.ini
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/html

# ---------- PHP dependencies (no dev packages)
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader

# ---------- Front-end assets (Tailwind scans vendor pagination views, so vendor/ is needed)
FROM node:22-slim AS assets
WORKDIR /app
COPY --from=vendor /var/www/html /app
RUN npm ci --no-audit --no-fund && npm run build

# ---------- Final image
FROM base
COPY --from=vendor /var/www/html /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
COPY deploy/start.sh /usr/local/bin/sendian-start
COPY deploy/env-defaults.sh /usr/local/bin/sendian-env-defaults
COPY deploy/embedded-db.sh /usr/local/bin/sendian-embedded-db
RUN chmod +x /usr/local/bin/sendian-start \
    && rm -rf node_modules tests e2e .git \
    && chown -R www-data:www-data storage bootstrap/cache
# Defaults for a container deployment; every one can be overridden by the platform's variables.
ENV APP_NAME="Sendian pharma store" APP_ENV=production APP_DEBUG=false APP_LOCALE=ar APP_FALLBACK_LOCALE=en \
    LOG_CHANNEL=stderr DB_CONNECTION=pgsql SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database \
    MAIL_MAILER=log TRUSTED_PROXIES=* PORT=8080
EXPOSE 8080
CMD ["sendian-start"]

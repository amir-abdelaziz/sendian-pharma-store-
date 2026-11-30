# Sendian pharma store — production image (web server + queue worker + scheduler in one container).
# Used by Railway (railway.json) and works with any Docker host.

# ---------- PHP runtime with the extensions the app needs
FROM php:8.3-apache AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev unzip \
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
RUN chmod +x /usr/local/bin/sendian-start \
    && rm -rf node_modules tests e2e .git \
    && chown -R www-data:www-data storage bootstrap/cache
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=8080
EXPOSE 8080
CMD ["sendian-start"]

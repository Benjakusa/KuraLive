FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --ignore-platform-req=ext-sockets --ignore-platform-req=ext-gd
COPY . .
RUN APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DATABASE_URL=postgresql://build:build@localhost/build composer dump-autoload --optimize --no-dev

FROM ghcr.io/roadrunner-server/roadrunner:2025.1.15 AS roadrunner

FROM php:8.3-cli-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev libssl-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) bcmath gd intl opcache pcntl pdo_pgsql sockets zip \
    && pecl install redis \
    && pecl install scrypt-2.0.1 \
    && docker-php-ext-enable redis scrypt \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=roadrunner /usr/bin/rr /var/www/html/rr
COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/request-limits.ini /usr/local/etc/php/conf.d/zz-request-limits.ini
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod +x /var/www/html/rr \
    && chown -R www-data:www-data storage bootstrap/cache /var/www/html/rr /var/www/html/rr.yaml
USER www-data
EXPOSE 8000
CMD ["sh", "-c", "exec php artisan octane:start --server=roadrunner --rr-config=rr.yaml --host=0.0.0.0 --port=\"${PORT:-8000}\" --workers=\"${OCTANE_WORKERS:-4}\" --max-requests=\"${OCTANE_MAX_REQUESTS:-1000}\""]

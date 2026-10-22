FROM php:8.4.1-cli-bookworm AS php-dependencies
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && docker-php-ext-install pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.8.12 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY backend/ ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --classmap-authoritative --no-scripts

FROM node:24.11.0-alpine3.22 AS web-assets
WORKDIR /app
COPY web/package.json web/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit
COPY web/ ./
RUN npm run build

FROM php:8.4.1-fpm-bookworm AS runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev procps unzip \
    && docker-php-ext-install -j"$(nproc)" bcmath opcache pcntl pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/backend
COPY backend/ ./
COPY --from=php-dependencies /app/vendor ./vendor
COPY --from=web-assets /app/dist ./public/build
RUN rm -f bootstrap/cache/*.php \
    && php artisan package:discover --ansi \
    && chmod -R u=rwX,go=rX /var/www/backend \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
CMD ["php-fpm"]

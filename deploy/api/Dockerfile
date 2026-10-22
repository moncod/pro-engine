# syntax=docker/dockerfile:1.7
ARG SOURCE_DIGEST=unrecorded

FROM composer:2.8.12 AS php-dependencies
WORKDIR /src
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts

FROM node:24.11.0-alpine AS web-build
WORKDIR /src
RUN apk add --no-cache php84 php84-dom php84-fileinfo php84-mbstring php84-openssl php84-pdo php84-pdo_sqlite php84-phar php84-session php84-tokenizer php84-xml \
    && ln -s /usr/bin/php84 /usr/bin/php
COPY package.json package-lock.json ./
RUN npm ci --legacy-peer-deps
COPY --from=php-dependencies /src/vendor vendor
COPY artisan composer.json ./
COPY app app
COPY bootstrap bootstrap
COPY config config
COPY routes routes
COPY database database
COPY resources resources
COPY public public
COPY vite.config.ts tsconfig.json components.json ./
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && touch /tmp/build.sqlite \
    && CACHE_STORE=array SESSION_DRIVER=array DB_CONNECTION=sqlite DB_DATABASE=/tmp/build.sqlite php artisan package:discover --ansi \
    && CACHE_STORE=array SESSION_DRIVER=array DB_CONNECTION=sqlite DB_DATABASE=/tmp/build.sqlite php artisan wayfinder:generate --with-form
RUN npm run build

FROM php:8.4.13-fpm-alpine3.22
ARG SOURCE_DIGEST
LABEL org.opencontainers.image.title="TOR2Build API" \
      org.opencontainers.image.revision="${SOURCE_DIGEST}"
RUN apk add --no-cache nginx supervisor icu-libs libzip libpq oniguruma \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev oniguruma-dev postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" bcmath intl mbstring opcache pcntl pdo_pgsql zip \
    && apk del .build-deps
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --from=php-dependencies --chown=www-data:www-data /src/vendor vendor
COPY --from=web-build --chown=www-data:www-data /src/public/build public/build
COPY deploy/api/php.ini /usr/local/etc/php/conf.d/zz-tor2build.ini
COPY deploy/api/entrypoint.sh /usr/local/bin/tor2build-entrypoint
COPY deploy/nginx/nginx.conf /etc/nginx/nginx.conf
COPY deploy/nginx/default.conf /etc/nginx/http.d/default.conf
COPY deploy/api/supervisord.conf /etc/supervisord.conf
RUN chmod 0555 /usr/local/bin/tor2build-entrypoint \
    && mkdir -p /run/nginx /var/lib/nginx/logs storage/framework/{cache,sessions,views} storage/logs \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache /run/nginx /var/lib/nginx \
    && ln -sf /dev/stderr /var/lib/nginx/logs/error.log
USER www-data
EXPOSE 8080
ENTRYPOINT ["tor2build-entrypoint"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]

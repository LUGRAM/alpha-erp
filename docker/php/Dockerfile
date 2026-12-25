FROM php:8.3-fpm-alpine AS base
RUN apk add --no-cache libpq icu-libs icu-data-full libzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev icu-dev libzip-dev \
 && docker-php-ext-install pdo_pgsql intl zip bcmath opcache \
 && apk del .build-deps
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

FROM base AS dev
ARG UID=1000
ARG GID=1000
RUN apk add --no-cache shadow \
 && usermod -u ${UID} www-data && groupmod -g ${GID} www-data
USER www-data

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM base AS prod
COPY docker/php/opcache-prod.ini /usr/local/etc/php/conf.d/opcache-prod.ini
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM nginxinc/nginx-unprivileged:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public
USER nginx

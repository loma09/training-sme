FROM composer:2 AS composer-bin

FROM php:8.3-apache-bookworm AS backend

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev mariadb-client unzip \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip \
    && a2enmod rewrite \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' '<Directory /var/www/html/public>' '    AllowOverride All' '</Directory>' > /etc/apache2/conf-available/training-sme.conf \
    && a2enconf training-sme \
    && rm -rf /var/lib/apt/lists/*

RUN apt-get update \
    && apt-get install -y --no-install-recommends libreoffice-impress fonts-dejavu-core fonts-liberation poppler-utils \
    && rm -rf /var/lib/apt/lists/*

RUN printf '%s\n' 'upload_max_filesize=10M' 'post_max_size=12M' 'max_execution_time=60' \
    > "$PHP_INI_DIR/conf.d/training-uploads.ini"

COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY . .

RUN mkdir -p bootstrap/cache storage/app/private storage/app/backups storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && php artisan filament:assets --no-interaction \
    && chown -R www-data:www-data bootstrap/cache storage

FROM node:22-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY vite.config.js ./
COPY --from=backend /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

FROM backend AS app
COPY --from=frontend /app/public/build public/build

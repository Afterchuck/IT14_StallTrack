FROM composer:2 AS composer-dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts

FROM node:24-alpine AS frontend-assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY vite.config.js .
COPY public ./public
RUN npm run build

FROM php:8.3-apache AS app
# Apache reads ${PORT} from the environment at start-up, so hosts that assign a port can override it.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip curl \
    && docker-php-ext-install intl pdo_mysql zip \
    && a2enmod rewrite \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . .
COPY --from=composer-dependencies /app/vendor ./vendor
COPY --from=frontend-assets /app/public/build ./public/build
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

# The commit is injected by the pipeline (--build-arg GIT_COMMIT=<sha>); declared late so a new commit keeps the cached layers above.
ARG GIT_COMMIT=""
ENV GIT_COMMIT=${GIT_COMMIT} \
    PORT=80

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl -fsS "http://localhost:${PORT}/health" || exit 1

EXPOSE 80
# Migrations run on start by default (local docker compose). Production sets MIGRATE_ON_START=false because the
# deploy job runs them once, before the new container replaces the old one, so they never run twice at once.
CMD ["sh", "-c", "if [ \"${MIGRATE_ON_START:-true}\" = \"true\" ]; then php artisan migrate --force || exit 1; fi; php artisan view:cache && exec apache2-foreground"]

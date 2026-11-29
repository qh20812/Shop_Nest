# syntax=docker/dockerfile:1.7
#
# Production image for ShopNest (Laravel 13 + Inertia/React).
#
# Stage 1 "deps"   : install PHP dependencies (composer, no dev packages)
# Stage 2 "assets" : build the Vite client bundle. Wayfinder's Vite plugin shells
#                    out to `php artisan wayfinder:generate`, so PHP is required here.
# Stage 3 "runtime": php-fpm only. Nginx lives in a separate container (see
#                    docker-compose.prod.yml) and talks FastCGI to this image.

FROM php:8.4-cli AS deps

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring exif bcmath gd zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Composer metadata first so the dependency layer is cached across app changes.
COPY composer.json composer.lock ./

# --no-scripts: artisan is not available yet (app files are copied below).
RUN composer install \
        --no-dev \
        --no-scripts \
        --prefer-dist \
        --no-interaction \
        --no-progress

FROM deps AS assets

RUN apt-get update && apt-get install -y --no-install-recommends curl ca-certificates \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

COPY . .

# Artisan needs an APP_KEY to boot during asset generation; this value never
# reaches runtime (the real key comes from the environment at deploy time).
ENV APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    APP_ENV=production

RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && npm ci --no-audit --no-fund \
    && npm run build \
    && rm -rf node_modules

FROM php:8.4-fpm AS runtime

LABEL org.opencontainers.image.title="shopnest" \
      org.opencontainers.image.description="ShopNest marketplace (Laravel + Inertia/React)" \
      org.opencontainers.image.source="https://github.com/qh20812/Shop_Nest"

WORKDIR /var/www

RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring exif pcntl bcmath gd zip opcache \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /usr/local/etc/php-fpm.d/zz-docker.conf

COPY deploy/php/php.ini /usr/local/etc/php/conf.d/zz-shopnest.ini
COPY deploy/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY deploy/php/entrypoint.sh /usr/local/bin/shopnest-entrypoint
RUN chmod +x /usr/local/bin/shopnest-entrypoint

COPY --from=assets --chown=www-data:www-data /app /var/www

RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# The FPM master stays root (it must bind the pool and write its pid); workers
# drop to www-data through deploy/php/www.conf.
EXPOSE 9000

# FPM answers on 9000; anything else means the container is not serving requests.
# No shell, no variables: a plain TCP probe.
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD ["php", "-r", "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]

ENTRYPOINT ["shopnest-entrypoint"]
CMD ["php-fpm", "--nodaemonize"]

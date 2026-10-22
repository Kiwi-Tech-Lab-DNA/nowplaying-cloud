# nowplaying-cloud — Laravel (kiwi house template: php-fpm + nginx + supervisord)
# + a headless `songrec`, lifted from ../songid/Dockerfile (which runs it in prod).
#
# Base is Debian *trixie*: songrec's non-optional soup3 needs libsoup-3.0 >= 3.4,
# bookworm only ships 3.2. No Vite stage — the dashboard doesn't use built assets.

# ---- stage 1: headless songrec ---------------------------------------------------
FROM rust:1-trixie AS songrec-build
RUN apt-get update && apt-get install -y --no-install-recommends \
        libclang-dev pkg-config build-essential \
        libasound2-dev libsoup-3.0-dev libpipewire-0.3-dev \
    && rm -rf /var/lib/apt/lists/*
ARG SONGREC_TAG=0.7.3
RUN cargo install songrec \
        --git https://github.com/marin-m/SongRec --tag "$SONGREC_TAG" \
        --no-default-features --root /usr/local

# ---- stage 2: composer deps ------------------------------------------------------
FROM composer:latest AS composer-deps
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --ignore-platform-reqs

# ---- stage 3: runtime ------------------------------------------------------------
FROM php:8.4.27-fpm-trixie

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx supervisor curl unzip libpq-dev libzip-dev \
        libasound2t64 libsoup-3.0-0 libpipewire-0.3-0t64 \
    && docker-php-ext-install pdo_pgsql zip bcmath opcache pcntl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=songrec-build /usr/local/bin/songrec /usr/local/bin/songrec
RUN songrec --help >/dev/null 2>&1 || (echo "songrec missing/broken" && exit 1)

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
COPY --from=composer-deps /app/vendor ./vendor
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
                storage/logs storage/app/public bootstrap/cache \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 775 storage bootstrap/cache

COPY docker/nginx/default.conf /etc/nginx/sites-available/default
RUN ln -sf /etc/nginx/sites-available/default /etc/nginx/sites-enabled/default
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-custom.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-docker.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=3s --start-period=10s --retries=3 \
    CMD curl -f http://localhost/health || exit 1
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-n", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

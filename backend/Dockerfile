FROM composer:2 AS vendor

WORKDIR /var/www/html
ARG APP_BUILD_ENV=production
COPY backend/composer.json backend/composer.lock ./
RUN if [ "$APP_BUILD_ENV" = "production" ]; then \
        composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader --ignore-platform-req=ext-opentelemetry; \
    else \
        composer install --prefer-dist --no-interaction --no-scripts --no-autoloader --ignore-platform-req=ext-opentelemetry; \
    fi
COPY backend/ ./
COPY docs/api/openapi.yaml /var/www/docs/api/openapi.yaml
RUN if [ "$APP_BUILD_ENV" = "production" ]; then \
        composer dump-autoload --no-dev --classmap-authoritative --no-scripts --ignore-platform-req=ext-opentelemetry; \
    else \
        composer dump-autoload --classmap-authoritative --no-scripts --ignore-platform-req=ext-opentelemetry; \
    fi

FROM php:8.4-fpm-bookworm AS app

ARG APP_BUILD_ENV=production

RUN apt-get update \
    && apt-get install -y --no-install-recommends $PHPIZE_DEPS libpq5 libpq-dev libcurl4-openssl-dev libonig-dev \
    && docker-php-ext-install curl mbstring pdo_pgsql pcntl bcmath opcache \
    && pecl install opentelemetry-1.5.0 \
    && docker-php-ext-enable opentelemetry \
    && if [ "$APP_BUILD_ENV" != "production" ]; then \
        pecl install xdebug \
        && docker-php-ext-enable xdebug \
        && printf '%s\n' 'xdebug.mode=off' 'xdebug.start_with_request=no' > /usr/local/etc/php/conf.d/99-xdebug.ini; \
    fi \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS libpq-dev libcurl4-openssl-dev libonig-dev \
    && apt-get install -y --no-install-recommends libpq5 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /var/www/html/ ./
COPY --from=vendor /var/www/docs/api/openapi.yaml /var/www/docs/api/openapi.yaml
COPY backend/docker/php/zz-cashflow.ini /usr/local/etc/php/conf.d/zz-cashflow.ini
COPY backend/docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000
CMD ["php-fpm", "-F"]
